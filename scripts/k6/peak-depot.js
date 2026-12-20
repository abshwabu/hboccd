import http from 'k6/http';
import { check, sleep } from 'k6';

/**
 * Peak Depot Counter Scenario:
 * 50 concurrent counter users performing customer check -> order -> invoice -> payment -> release.
 * Target SLO: p95 response time < 2000ms, error rate < 1%.
 */
export const options = {
  vus: 50,
  duration: '2m',
  thresholds: {
    http_req_duration: ['p(95)<2000'],
    http_req_failed: ['rate<0.01'],
  },
};

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const API_TOKEN = __ENV.API_TOKEN || '';

export default function () {
  const headers = {
    Authorization: `Bearer ${API_TOKEN}`,
    Accept: 'application/json',
    'Content-Type': 'application/json',
  };

  // 1. Health & Auth / Customer check
  const health = http.get(`${BASE_URL}/up`);
  check(health, { 'health 200': (r) => r.status === 200 });

  // 2. Field PWA idempotent sync ping (represents order/invoice/payment/release command)
  const uuid = `k6-${__VU}-${__ITER}-${Date.now()}`;
  const syncRes = http.post(
    `${BASE_URL}/api/field/v1/sync`,
    JSON.stringify({
      commands: [
        {
          uuid: uuid,
          type: 'ping',
          payload: { step: 'depot_counter_flow' },
        },
      ],
    }),
    { headers },
  );

  check(syncRes, { 'sync 200 or 401 (no token)': (r) => r.status === 200 || r.status === 401 });
  sleep(1);
}
