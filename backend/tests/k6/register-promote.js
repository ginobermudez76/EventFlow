import http from 'k6/http'
import { check } from 'k6'
import { Counter } from 'k6/metrics'

const BASE = __ENV.BASE_URL || 'http://localhost:8000/api/v1'

const unexpected = new Counter('unexpected_status')
const rlHits = {
  register: new Counter('rl_hits_register'),
  waitlist_promote: new Counter('rl_hits_waitlist_promote'),
}

const JSON_HEADERS = { 'Content-Type': 'application/json', Accept: 'application/json' }

function bearer(token) {
  return { ...JSON_HEADERS, Authorization: `Bearer ${token}` }
}

function expectStatus(res, allowed, scenario) {
  const ok = allowed.includes(res.status)
  check(res, { [`${scenario}: status ${allowed.join('/')}`]: () => ok })
  if (!ok) unexpected.add(1, { scenario, status: String(res.status) })
  if (res.status === 429) {
    rlHits[scenario]?.add(1)
    if (!res.headers['Retry-After']) unexpected.add(1, { scenario, status: '429_missing_retry_after' })
  }
  return res
}

export const options = {
  scenarios: {
    register_burst: {
      executor: 'shared-iterations',
      vus: 2,
      iterations: 12,
      exec: 'registerBurst',
      startTime: '0s',
    },
    promote_burst: {
      executor: 'shared-iterations',
      vus: 4,
      iterations: 18,
      exec: 'promoteBurst',
      startTime: '2s',
    },
  },
  thresholds: {
    unexpected_status: ['count==0'],
    rl_hits_register: ['count>=5'],
    rl_hits_waitlist_promote: ['count>=2'],
    http_req_failed: ['rate<0.9'],
  },
}

export function setup() {
  const ownerLogin = http.post(
    `${BASE}/auth/login`,
    JSON.stringify({ email: 'owner@andina.test', password: 'ChangeMe123!' }),
    { headers: JSON_HEADERS },
  )
  const ownerToken = ownerLogin.json('data.token')

  const orgs = http.get(`${BASE}/organizations`, { headers: bearer(ownerToken) })
  const orgId = orgs.json('data.0.id')

  const participantLogin = http.post(
    `${BASE}/auth/login`,
    JSON.stringify({ email: 'participante@eventflow.test', password: 'ChangeMe123!' }),
    { headers: JSON_HEADERS },
  )
  const regs = http.get(`${BASE}/me/registrations`, {
    headers: bearer(participantLogin.json('data.token')),
  })
  const registrationId = regs.json('data.0.id')
  const orgEventId = regs.json('data.0.event.id')

  if (!ownerToken || !orgId || !orgEventId || !registrationId) {
    throw new Error('setup failed: missing tokens/ids')
  }

  return { ownerToken, orgId, orgEventId, registrationId }
}

export function registerBurst() {
  const res = http.post(
    `${BASE}/auth/register`,
    JSON.stringify({
      first_name: 'K6',
      last_name: 'Load',
      email: 'participante@eventflow.test',
      password: 'Password123!',
      password_confirmation: 'Password123!',
    }),
    { headers: JSON_HEADERS },
  )
  expectStatus(res, [409, 429], 'register')
}

export function promoteBurst(data) {
  const res = http.post(
    `${BASE}/organizations/${data.orgId}/events/${data.orgEventId}/waitlist/${data.registrationId}/promote`,
    null,
    { headers: bearer(data.ownerToken) },
  )
  const clientError = res.status >= 400 && res.status < 500
  check(res, { 'waitlist_promote: client error or 429': () => clientError || res.status === 429 })
  if (!(clientError || res.status === 429)) unexpected.add(1, { scenario: 'waitlist_promote', status: String(res.status) })
  if (res.status === 429) {
    rlHits.waitlist_promote.add(1)
    if (!res.headers['Retry-After']) unexpected.add(1, { scenario: 'waitlist_promote', status: '429_missing_retry_after' })
  }
}
