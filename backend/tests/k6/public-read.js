import http from 'k6/http'
import { check } from 'k6'
import { Counter } from 'k6/metrics'

const BASE = __ENV.BASE_URL || 'http://localhost:8000/api/v1'

const rlHits = new Counter('rl_hits_public_read')
const unexpected = new Counter('unexpected_status')

export const options = {
  scenarios: {
    public_read_sustained: {
      executor: 'constant-arrival-rate',
      rate: 3,
      timeUnit: '1s',
      duration: '30s',
      preAllocatedVUs: 8,
      maxVUs: 15,
      exec: 'publicRead',
    },
  },
  thresholds: {
    unexpected_status: ['count==0'],
    rl_hits_public_read: ['count>=10'],
    http_req_failed: ['rate<0.9'],
  },
}

export function publicRead() {
  const res = http.get(`${BASE}/events`, {
    headers: { Accept: 'application/json' },
  })
  const ok = res.status === 200 || res.status === 429
  check(res, { 'public_read: status 200/429': () => ok })
  if (!ok) unexpected.add(1, { status: String(res.status) })
  if (res.status === 429) {
    rlHits.add(1)
    if (!res.headers['Retry-After']) unexpected.add(1, { status: '429_missing_retry_after' })
  }
}
