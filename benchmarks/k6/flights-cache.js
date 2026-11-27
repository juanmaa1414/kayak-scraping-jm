import http from 'k6/http';
import { check } from 'k6';

// Cache-hit performance baseline for GET /api/flights.
//
// Usage (from the repository root, against the compose stack):
//
//   docker run --rm --network host -i grafana/k6 run \
//     -e BASE_URL=http://127.0.0.1:8000 \
//     - < benchmarks/k6/flights-cache.js
//
// The setup phase performs one request so the search is cached. The load
// phase then runs 100 keep-alive virtual users for a fixed window against
// that warmed search. Every request in the measured phase must be a cache
// hit; the warm-up is intentionally excluded from the load tags.

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const DURATION = __ENV.DURATION || '30s';
const VUS = Number(__ENV.VUS || 100);
const WINDOW_DAYS = Number(__ENV.WINDOW_DAYS || 90);

function isoDate(daysAhead) {
  const date = new Date();
  date.setUTCDate(date.getUTCDate() + daysAhead);

  return date.toISOString().slice(0, 10);
}

const departureDate = __ENV.DEPARTURE_DATE || isoDate(WINDOW_DAYS);
const returnDate = __ENV.RETURN_DATE || isoDate(WINDOW_DAYS + 3);

const searchUrl =
  `${BASE_URL}/api/flights?origin=AGP&destination=MAD` +
  `&departure_date=${departureDate}&return_date=${returnDate}`;

export const options = {
  scenarios: {
    cache_hits: {
      executor: 'constant-vus',
      vus: VUS,
      duration: DURATION,
      gracefulStop: '5s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<80'],
  },
  summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

export function setup() {
  const response = http.get(searchUrl, { tags: { phase: 'warmup' } });

  check(response, {
    'warm-up response is 200': (result) => result.status === 200,
    'warm-up response has flights': (result) => Array.isArray(result.json('flights')),
  });

  return { searchUrl };
}

export default function (data) {
  const response = http.get(data.searchUrl, { tags: { phase: 'cache-hit' } });

  // Do not JSON-parse the full payload here: the load generator would spend
  // CPU on 34 KB of JSON per request and steal capacity from the server.
  // The warm-up already validates the body shape.
  check(response, {
    'cache-hit response is 200': (result) => result.status === 200,
    'cache-hit response is not empty': (result) => Boolean(result.body && result.body.length > 0),
  });
}

export function handleSummary(data) {
  const duration = data.metrics.http_req_duration;
  const requests = data.metrics.http_reqs;

  const summary = {
    target: searchUrl,
    vus: VUS,
    duration: DURATION,
    requests: requests ? requests.values.count : 0,
    rps: requests ? Number(requests.values.rate.toFixed(2)) : 0,
    p50_ms: duration ? Number(duration.values.med.toFixed(2)) : null,
    p95_ms: duration ? Number(duration.values['p(95)'].toFixed(2)) : null,
    p99_ms: duration ? Number(duration.values['p(99)'].toFixed(2)) : null,
    failed_rate: data.metrics.http_req_failed
      ? Number(data.metrics.http_req_failed.values.rate.toFixed(4))
      : null,
  };

  return {
    stdout: JSON.stringify(summary, null, 2) + '\n',
  };
}
