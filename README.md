# Kayak Flights Scraping API

A small REST API that serves normalized Kayak flight results for a route and
date pair. It scrapes Kayak through **ScrapingBee** (never directly), normalizes
the rendered HTML into a fixed JSON schema, and caches each search in **Redis**
for one hour.

The stack is deliberately small and reproducible: **PHP 8.5 + Laravel 13 +
Octane on FrankenPHP**, plus **Redis**, both running with Docker Compose.

---

## Stack

- **PHP 8.5** / **Laravel 13**
- **Laravel Octane** with the **FrankenPHP** driver
- **Redis 7** as the response cache (RDB persistence on a named volume)
- **ScrapingBee** as the scraping proxy (JS rendering)
- **Laravel Telescope** (SQLite) for local request/exception/log inspection
- **Pest** for the test suite
- **k6** script for the cache-hit performance baseline

OPcache is enabled for both the normal SAPI and `opcache.enable_cli`. FrankenPHP
runs Octane workers through the CLI SAPI, so this is mandatory for the cache-hit
latency target. The settings live in `docker/php/opcache.ini`; the image must be
rebuilt if you change them.

---

## Prerequisites

- Docker Engine 24+ with Docker Compose v2
- A **ScrapingBee API key** (the free tier is enough)
- 4+ CPU cores recommended for the performance baseline (8+ is better)

No local PHP or Composer installation is required.

---

## Quick start

```bash
git clone <repository-url>
cd kayak-scraping-jm

cp .env.example .env
# Put your real key in .env:
#   SCRAPINGBEE_API_KEY=your-key-here

docker compose up -d --build
```

The first boot can take a minute: the entrypoint installs Composer
dependencies, generates `APP_KEY` if it is empty, creates the SQLite file and
runs migrations, then starts Octane. Check readiness with:

```bash
docker compose ps
curl -s http://localhost:8000/health
```

Both `app` and `redis` report `healthy` when the stack is ready.

To stop everything:

```bash
docker compose down
# Add -v only if you also want to remove the Redis RDB volume:
# docker compose down -v
```

---

## Endpoints

### `GET /api/flights`

All four parameters are **required query-string parameters**. A path-parameter
form is deliberately not offered and returns `404`.

| Parameter        | Format / rule                                  |
|------------------|------------------------------------------------|
| `origin`         | three alphabetic characters, e.g. `AGP`        |
| `destination`    | three alphabetic characters, e.g. `MAD`        |
| `departure_date` | `YYYY-MM-DD`, today or a future date           |
| `return_date`    | `YYYY-MM-DD`, today or a future date           |

Invalid or missing parameters return `422` with the offending parameter named
in the validation errors, and no upstream scrape is attempted.

Kayak returns errors or empty pages for **past-date** searches, so the endpoint
rejects them as a client error (`422`) instead of leaking them into the
provider-failure path. Use future dates in every example.

```bash
DEPARTURE=$(date -u -d "+90 days" +%F)
RETURN=$(date -u -d "+93 days" +%F)

curl -s "http://localhost:8000/api/flights?origin=AGP&destination=MAD&departure_date=${DEPARTURE}&return_date=${RETURN}"
```

The response is the normalized schema required by the brief:

```json
{
  "flights": [
    {
      "price": 92,
      "currency": "USD",
      "origin": { "code": "AGP", "city": "Malaga" },
      "destination": { "code": "MAD", "city": "Madrid Barajas" },
      "departure": "2027-05-10T08:35:00",
      "arrival": "2027-05-10T09:45:00",
      "durationInMinutes": 70,
      "stopCount": 0,
      "flightNumber": null,
      "marketingCarrier": { "code": "UX", "name": "Air Europa" },
      "operatingCarrier": { "code": "UX", "name": "Air Europa" }
    }
  ]
}
```

Notes on the schema:

- `departure` and `arrival` are local wall-clock times at their respective
  airports, formatted as ISO 8601 without an offset (`Y-m-d\TH:i:s`).
- `flightNumber` is `null` when Kayak's results cards do not expose it. The
  cards used by this application do not expose it, so it is `null` by design.
- `operatingCarrier` equals `marketingCarrier` unless Kayak exposes a separate
  operating carrier. The results cards used here do not, so both are populated
  from the marketing carrier.
- The price shown on a result card is the itinerary price. Because the response
  is a flat list of legs, that same itinerary price is attached to each leg of
  the result.
- The `flights` array contains the outbound and return legs rendered by Kayak.
  The page used in the probe produced 100 legs (50 round-trip results).

### `GET /health`

```bash
curl -s http://localhost:8000/health
```

```json
{
  "status": "ok",
  "timestamp": "2026-11-27T00:58:51+00:00",
  "lastScrapeAgeSeconds": 0
}
```

`lastScrapeAgeSeconds` is the age in seconds of the most recent successful
scrape, or `null` before the first successful scrape. It never triggers a
search.

### `GET /telescope`

Telescope is served when `TELESCOPE_ENABLED=true` and the application is in the
`local` environment:

```text
http://localhost:8000/telescope
```

It records incoming requests, exceptions and log entries (including the
provider-failure WARN trail). The high-volume watchers (queries, cache, Redis,
events, models, client requests, etc.) are disabled by default because each one
writes synchronously to SQLite; enable them through the `TELESCOPE_*_WATCHER`
variables in `config/telescope.php` if you need them.

---

## Configuration

All configuration is environment-driven; no API key or provider URL is
hardcoded.

| Variable | Default (`.env.example` / compose) | Purpose |
|---|---|---|
| `APP_PORT` | `8000` | Host port published by compose |
| `APP_ENV` | `local` | Application environment |
| `APP_DEBUG` | `true` | Debug mode |
| `APP_URL` | `http://localhost:8000` | Public application URL |
| `CACHE_STORE` | `redis` | Cache driver |
| `CACHE_PREFIX` | `kayak_flights` | Redis key prefix |
| `CACHE_TTL_SECONDS` | `3600` | Response cache TTL |
| `REDIS_CLIENT` | `phpredis` | Redis client (extension is installed) |
| `REDIS_HOST` | `redis` | Compose service hostname |
| `REDIS_PORT` | `6379` | Redis port |
| `REDIS_PASSWORD` | `null` | Redis password |
| `DB_CONNECTION` | `sqlite` | Telescope / framework database |
| `DB_DATABASE` | `/app/database/database.sqlite` | SQLite file (bind-mounted project) |
| `SESSION_DRIVER` | `array` | Session driver |
| `QUEUE_CONNECTION` | `sync` | Queue driver |
| `SCRAPING_PROVIDER` | `scrapingbee` | Provider selector (only ScrapingBee implemented) |
| `SCRAPINGBEE_API_KEY` | empty | **Your ScrapingBee key** |
| `SCRAPINGBEE_BASE_URL` | `https://app.scrapingbee.com/api/v1` | Provider endpoint |
| `SCRAPINGBEE_RENDER_JS` | `true` | Ask the provider to render JavaScript |
| `SCRAPINGBEE_COUNTRY_CODE` | `es` | Provider country code |
| `SCRAPINGBEE_WAIT_MS` | `8000` | Extra wait after load for Kayak results (ms) |
| `SCRAPER_TIMEOUT` | `60` | HTTP timeout for the provider call (s) |
| `OCTANE_WORKERS` | `8` | Pinned Octane worker count (`--workers`) |
| `TELESCOPE_ENABLED` | `true` | Enable Telescope recording and UI |

Redis is configured in `compose.yaml` with `maxmemory 512mb`,
`maxmemory-policy allkeys-lru`, `timeout 300`, default RDB save points and a
named volume (`redis-data`) so RDB copies survive container recreation.

### Changing PHP code in the running stack

The source is bind-mounted, but Octane keeps application code in memory. After
changing PHP code, restart the app container:

```bash
docker compose restart app
```

---

## How it works

### Provider seam

`App\Contracts\ScrapingProvider` exposes `fetchHtml(string $url): string`.
`FlightsScrapingBeeAdapter` is the only implementation. It:

- reads the API key, base URL, render options, wait and timeout from
  environment-backed config;
- builds the ScrapingBee request with `render_js`, `country_code`, `wait` and
  `timeout`;
- translates non-2xx responses, transport errors, timeouts and missing
  credentials into the typed `ScrapingException` family;
- retries **provider-attributable** failures (HTTP 5xx, HTTP 429, transport
  errors, timeouts) twice, for **three attempts total**, with a short backoff;
- fails fast for configuration errors and other 4xx responses;
- has no code path that calls Kayak directly.

The Kayak target URL is built by `KayakResultsUrlBuilder` as:

```text
https://www.kayak.com/flights/{ORIGIN}-{DESTINATION}/{departure}/{return}?ucs=n8pldp&sort=bestflight_a
```

### Parsing

`KayakHtmlParser` turns the rendered results page into typed `Flight`,
`Airport`, `Carrier` and `FlightsResult` DTOs. It reads the search dates and
currency from the page, then walks the rendered result cards and their legs.
Any missing required field aborts the whole parse with
`UnparseableFlightContentException`; a partial flight is never returned.

The fixtures in `tests/Fixtures/kayak/` are trimmed captures of a real
ScrapingBee probe. The valid fixture, a blocked/captcha variant and an
incomplete-record variant drive the parser tests.

### Cache

`FlightsService` is the only coordinator:

1. checks Redis under `flights:{origin}:{destination}:{departure_date}:{return_date}`;
2. on a hit, returns the cached normalized payload;
3. on a miss or expiry, fetches HTML through the provider, parses it, stores the
   payload with `CACHE_TTL_SECONDS`, and updates `flights:last_scrape_at`
   (epoch seconds, no TTL);
4. returns the payload.

Expired entries are never served. A failed re-scrape surfaces as a provider
failure. Different parameter sets are separate cache entries.

### Failure policy

- A cache miss/expired entry where the provider fails yields **HTTP 502**:

  ```json
  { "error": { "code": "scraping_provider_failure", "message": "The scraping provider could not complete the search." } }
  ```

- A missing provider API key yields **HTTP 500** with
  `{"error":{"code":"scraping_provider_configuration", ...}}`.
- Every 502 emits exactly **one WARN entry** on the application's default log
  channel, with message `SCRAPING_PROVIDER_FAILURE` and structured context:
  `event`, `params` (the four search parameters), `provider`, `reason`,
  `http_status`, `latency_ms` and `attempts`. There is no dedicated scraping
  channel; the event code is the stable grep/alert pattern.
- No stale response is served under any circumstance.

Retries are capped at three attempts, so the worst-case added latency during a
provider outage stays bounded, and the single WARN fires after the final
attempt.

---

## Tests

The suite covers the URL builder, adapter success/retry/timeout/configuration
paths, DTO serialization, parser fixtures, cache behavior, query validation,
failure rendering and the health endpoint.

```bash
docker compose exec app ./vendor/bin/pest
# or:
docker compose exec app php artisan test
```

All 40 tests / 337 assertions pass in the shipped stack.

---

## Performance baseline

The committed script is `benchmarks/run-cache-baseline.sh`, with the k6 scenario
in `benchmarks/k6/flights-cache.js`.

```bash
# Start the stack first, then:
./benchmarks/run-cache-baseline.sh
```

What it does:

- temporarily recreates the app with `TELESCOPE_ENABLED=false` (Telescope writes
  synchronously to SQLite and would measure the dev tool, not the API);
- flushes Redis so the warm-up request is a cache miss;
- runs one warm-up request, then 100 keep-alive virtual users for 30 seconds
  against the warmed search;
- reports p50/p95/p99 and RPS, and enforces the **p95 < 80 ms** threshold;
- restores the previous Telescope setting on exit (including on failure or
  Ctrl-C).

### Measured on this host (honest result)

The target is **p95 < 80 ms** for cache hits. On the 8-core **shared**
workstation used to build this project, the measured results were:

| Scenario | p95 |
|---|---|
| Telescope on, default watchers, SQLite in rollback journal | ~2.8 s |
| Telescope on, reduced watchers + SQLite WAL/`busy_timeout` | ~334 ms |
| Telescope off, `/api/flights` (100 VUs, 100-flight payload) | **116–159 ms** |
| Telescope off, `/health` control (same 100 VUs) | **72–90 ms** |

The `/health` control is the important one: even a tiny response is already at
~72–90 ms p95 with 100 concurrent clients on this host. The host load average
was above 8–10 on 8 shared cores during the runs (desktop, browser, editor,
other services), while Redis CPU stayed around 10–15%. In other words, the
remaining gap is host contention, not the cache or the Redis hop.

Telescope was the first suspect and was investigated first:

1. **Telescope on** made latency and SQLite write volume explode; a 30-second
   run produced a 747 MB DB plus a 1.3 GB WAL. WAL + `synchronous=NORMAL` +
   `busy_timeout=5000` reduced but did not remove the overhead.
2. **Worker counts** 4 / 8 / 12 were compared; 8 workers was the best balance
   on this 8-core host, and 12 oversubscribed it.
3. **OPcache** was confirmed active inside the `frankenphp` SAPI
   (`opcache.enable=1`, `opcache.enable_cli=1`), so that was not the gap.

The 80 ms target remains the target; it is not silently lowered. The script is
shipped and is expected to pass on a **dedicated idle multi-core host**. On this
shared workstation the threshold fails, and that is documented here rather than
hidden. To reproduce a passing run, run the script on a host with enough idle
cores for both the 8 Octane workers and the load generator.

---

## Scraping probes and parser fixtures

A dev-only probe command stores the raw HTML received from the provider as a
timestamped artifact. Re-reading a probe never performs another network call.

```bash
docker compose exec app php artisan scrape:probe \
  --origin=AGP \
  --destination=MAD \
  --departure-date=2027-03-12 \
  --return-date=2027-03-15
```

Artifacts are written to `storage/app/scraping-probes/` (git-ignored). Open the
stored `.html` file directly to inspect it; no ScrapingBee credit is spent.
Curated, trimmed captures are committed under `tests/Fixtures/kayak/` for the
parser tests.

---

## Why ScrapingBee?

Kayak's results page is JavaScript-heavy and aggressively bot-protected.
ScrapingBee offers JS rendering, a simple HTTP API, configurable waits and a
free tier that is sufficient for a technical test. The provider sits behind a
small contract, so another proxy can be added without touching the service,
controller or parser.

## Why Redis, and why one hour?

Redis gives a shared, fast cache that survives Octane worker restarts and
container recreation (RDB persistence on a named volume). The key includes all
four search parameters and the TTL is 3600 seconds, matching the brief. The
cache is filled on demand; there is no background refresh job.

The **no-stale** policy is deliberate: an expired entry plus a failed re-scrape
returns a `502`, never old data. The uniform `SCRAPING_PROVIDER_FAILURE` WARN
trail exists so a future alert can watch one event code instead of parsing
free-form messages.

## Known limitations

- **Markup churn**: Kayak's generated markup and CSS class names change without
  notice. The parser leans on semantic attributes and structure, and the
  fixture suite pinpoints breakage; a change still surfaces as a clean `502`
  plus WARN, never corrupt JSON.
- **ScrapingBee free tier**: rate/credit limited. The 1-hour cache caps upstream
  calls to roughly one per parameter set per hour; `429` responses are treated
  as provider-attributable and retried.
- **Per-request JS-render latency**: a cache miss pays ScrapingBee's render and
  wait time (the probe took ~13 seconds for this route). Cache hits do not.
- **Result fields**: `flightNumber` is `null` because the results cards do not
  expose it; `operatingCarrier` mirrors the marketing carrier for the same
  reason; airport city labels come from the page (`Malaga`, `Madrid Barajas`).
  Prices are itinerary prices repeated on each leg of that itinerary.
- **Telescope on SQLite**: fine for this two-service technical test, but its
  synchronous writes are a real load cost and its database can grow quickly.
  The default watcher set is intentionally reduced; enable more only when
  needed.
- **Shared-host performance**: see the measured results above. A dedicated
  multi-core host is required to reproduce the 80 ms p95 target reliably.
