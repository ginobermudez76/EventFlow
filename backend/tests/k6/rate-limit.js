import http from 'k6/http'
import { check } from 'k6'
import { Counter } from 'k6/metrics'

const BASE = __ENV.BASE_URL || 'http://localhost:8000/api/v1'

const unexpected = new Counter('unexpected_status')
const rlHits = {
  public_read: new Counter('rl_hits_public_read'),
  login: new Counter('rl_hits_login'),
  registration_write: new Counter('rl_hits_registration_write'),
  qr_issue: new Counter('rl_hits_qr_issue'),
  checkin: new Counter('rl_hits_checkin'),
}

const JSON_HEADERS = { 'Content-Type': 'application/json', Accept: 'application/json' }

function bearer(token) {
  return { ...JSON_HEADERS, Authorization: `Bearer ${token}` }
}

function uuid() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16)
  })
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
    public_read_sustained: {
      executor: 'constant-arrival-rate',
      rate: 2,
      timeUnit: '1s',
      duration: '40s',
      preAllocatedVUs: 5,
      maxVUs: 10,
      exec: 'publicRead',
      startTime: '0s',
    },
    login_burst: {
      executor: 'shared-iterations',
      vus: 2,
      iterations: 12,
      exec: 'loginBurst',
      startTime: '2s',
    },
    registration_write_burst: {
      executor: 'shared-iterations',
      vus: 4,
      iterations: 18,
      exec: 'registrationWrite',
      startTime: '4s',
    },
    qr_issue_burst: {
      executor: 'shared-iterations',
      vus: 3,
      iterations: 14,
      exec: 'qrIssue',
      startTime: '6s',
    },
    checkin_burst: {
      executor: 'shared-iterations',
      vus: 6,
      iterations: 35,
      exec: 'checkin',
      startTime: '8s',
    },
  },
  thresholds: {
    unexpected_status: ['count==0'],
    rl_hits_login: ['count>=5'],
    rl_hits_registration_write: ['count>=2'],
    rl_hits_qr_issue: ['count>=3'],
    rl_hits_checkin: ['count>=3'],
    rl_hits_public_read: ['count>=10'],
    http_req_failed: ['rate<0.9'],
  },
}

export function setup() {
  const participantLogin = http.post(
    `${BASE}/auth/login`,
    JSON.stringify({ email: 'participante@eventflow.test', password: 'ChangeMe123!' }),
    { headers: JSON_HEADERS },
  )
  const participantToken = participantLogin.json('data.token')

  const regs = http.get(`${BASE}/me/registrations`, { headers: bearer(participantToken) })
  const registrationId = regs.json('data.0.id')
  const publicEventId = regs.json('data.0.event.id')

  const ownerLogin = http.post(
    `${BASE}/auth/login`,
    JSON.stringify({ email: 'owner@andina.test', password: 'ChangeMe123!' }),
    { headers: JSON_HEADERS },
  )
  const ownerToken = ownerLogin.json('data.token')

  const orgs = http.get(`${BASE}/organizations`, { headers: bearer(ownerToken) })
  const orgId = orgs.json('data.0.id')

  const events = http.get(`${BASE}/organizations/${orgId}/events`, { headers: bearer(ownerToken) })
  const orgEventId = events.json('data.0.id')

  if (!participantToken || !registrationId || !ownerToken || !orgId || !orgEventId || !publicEventId) {
    throw new Error(`setup failed: tokens/ids missing (login=${participantLogin.status}, regs=${regs.status})`)
  }

  return { participantToken, registrationId, ownerToken, orgId, orgEventId, publicEventId }
}

export function publicRead() {
  const res = http.get(`${BASE}/events`, { headers: JSON_HEADERS })
  expectStatus(res, [200, 429], 'public_read')
}

export function loginBurst() {
  const res = http.post(
    `${BASE}/auth/login`,
    JSON.stringify({ email: 'k6-load@example.test', password: 'WrongPassword1!' }),
    { headers: JSON_HEADERS },
  )
  expectStatus(res, [401, 429], 'login')
}

export function registrationWrite(data) {
  const res = http.post(
    `${BASE}/events/${data.publicEventId}/registrations`,
    JSON.stringify({}),
    { headers: { ...bearer(data.participantToken), 'Idempotency-Key': uuid() } },
  )
  expectStatus(res, [409, 429], 'registration_write')
}

export function qrIssue(data) {
  const res = http.post(`${BASE}/registrations/${data.registrationId}/qr`, null, {
    headers: bearer(data.participantToken),
  })
  expectStatus(res, [200, 201, 429], 'qr_issue')
}

export function checkin(data) {
  const res = http.post(
    `${BASE}/organizations/${data.orgId}/events/${data.orgEventId}/attendance`,
    JSON.stringify({ qr_token: 'k6-invalid-token' }),
    { headers: bearer(data.ownerToken) },
  )
  const clientError = res.status >= 400 && res.status < 500
  check(res, { 'checkin: client error or 429': () => clientError || res.status === 429 })
  if (!(clientError || res.status === 429)) unexpected.add(1, { scenario: 'checkin', status: String(res.status) })
  if (res.status === 429) {
    rlHits.checkin.add(1)
    if (!res.headers['Retry-After']) unexpected.add(1, { scenario: 'checkin', status: '429_missing_retry_after' })
  }
}
