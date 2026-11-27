# Tasks

## 1. Scaffold & runtime

- [x] 1.1 Initialize the git repository and create the Laravel 13 / PHP 8.5 application skeleton at the repo root (keep `openspec/` and the test brief in place; add `.gitignore` for vendor, storage artifacts and `.env`; enforce `declare(strict_types=1)` in all app PHP files). Verify: `composer validate` passes, `php artisan --version` runs, and no file under `app/` lacks `declare(strict_types=1)`.
- [x] 1.2 Install Laravel Octane with the FrankenPHP driver and add a Dockerfile based on the official FrankenPHP image (PHP 8.5) plus an entrypoint that installs dependencies, migrates, and boots Octane. Verify: the image builds and Octane answers a request inside the container.
- [x] 1.3 Add `compose.yaml` with two services: `app` (Octane/FrankenPHP) and `redis` configured with `maxmemory 512mb`, `maxmemory-policy allkeys-lru`, `timeout 300` and default RDB persistence; mount the Redis data directory on a named volume so RDB copies survive container recreation, and give both services healthchecks. Verify: `docker compose up -d --build` leaves both services healthy, `redis-cli CONFIG GET maxmemory` / `CONFIG GET timeout` report the configured values, and after `docker compose up --force-recreate redis` a previously set key still exists.
- [x] 1.4 Add `.env.example` and config: `CACHE_STORE=redis`, `CACHE_TTL_SECONDS=3600`, `SCRAPER_TIMEOUT`, `SCRAPING_PROVIDER=scrapingbee`, `SCRAPINGBEE_API_KEY`, `SCRAPINGBEE_BASE_URL`, `OCTANE_WORKERS` (pinned worker count), Redis connection vars. Verify: the app boots against Redis without errors, `OCTANE_WORKERS` is honored by the running container, and no real secret is committed (clean `git status`).

## 2. Scraping provider seam

- [x] 2.1 Define the `ScrapingProvider` contract, the Kayak results-URL builder (`/flights/{O}-{D}/{dep}/{ret}?ucs=n8pldp&sort=bestflight_a`) and the typed exception family (provider HTTP error, provider timeout, unconfigured provider). Verify: a unit test asserts the built URL from the four search params.
- [x] 2.2 Implement `FlightsScrapingBeeAdapter` against the contract: env-driven API key, base URL, render options and timeout; non-2xx responses, transport errors and a missing key translate into the typed exceptions; provider-attributable failures (5xx, 429, transport/timeout) are retried twice — three attempts in total, short backoff — while configuration errors and other 4xx fail fast without retry; no code path calls Kayak directly. Verify: Pest tests with `Http::fake` covering success (HTML returned), a transient 500 recovered on retry (exactly two upstream calls, HTML returned), 5xx on all three attempts (typed HTTP error), timeout (typed timeout error) and missing key (typed unconfigured error, single call).
- [x] 2.3 Add a dev-only artisan command that scrapes a route/date pair through the provider and stores the raw HTML response as a timestamped artifact — future dates by default — for later inspection and as the source of parser fixtures. Verify: running it once writes the stored file, and inspecting the HTML afterwards reads that file without any network call.

## 3. Parser & DTOs

- [x] 3.1 Add fully-typed DTOs `Airport`, `Carrier`, `Flight` and `FlightsResult` (strict types, type hints on every property and method) whose array output matches the brief's schema exactly (ISO 8601 times, integer durations/stops, nullable `flightNumber` only). Verify: a unit test asserts the array shape (keys and types) against the required schema.
- [ ] 3.2 Implement `KayakHtmlParser` with committed fixtures sourced from the stored provider probes (2.3): a valid results page, a blocked/captcha variant, and a record missing a required field. Verify: Pest unit tests show the valid fixture parses into flight DTOs, the blocked variant throws `UnparseableFlightContent`, and the incomplete record throws `UnparseableFlightContent` (no partial flight is ever returned).

## 4. Endpoint, cache & failure policy

- [ ] 4.1 Implement `FlightsService`: cache lookup/store via the `Cache` facade keyed by the four params with TTL from `CACHE_TTL_SECONDS`, scraping through the injected adapter and parser, and updating `flights:last_scrape_at` on every successful scrape. Verify: a feature test shows two identical requests produce exactly one upstream call and identical JSON.
- [ ] 4.2 Implement the thin `FlightsController` and a single `GET /api/flights` route where all four params arrive on the query string only (no path-parameter route): query validation only (all four params required, dates as `YYYY-MM-DD` and today-or-future, codes as three alphabetic characters), then delegate to `FlightsService` and map its result to the response — no coordination logic in the controller. Verify: feature tests show a valid search returns `200` with a `flights` array, each missing/invalid parameter — including a past date — returns `422` naming the parameter, and a path-parameter form returns `404`.
- [ ] 4.3 Implement the failure rendering: the exception handler answers `502` with `{"error":{"code":"scraping_provider_failure","message":"…"}}` and emits one WARN `SCRAPING_PROVIDER_FAILURE` entry on the application's default log channel — with structured context (provider, reason, HTTP status, params, latency, attempts) and no dedicated scraping channel; a missing provider key answers `500` with a configuration-error code. Verify: feature tests assert the `502` body, exactly one WARN entry via a log spy, and the `500` path.
- [ ] 4.4 Implement `GET /health`: `status` "ok", `timestamp` in ISO 8601, and `lastScrapeAgeSeconds` derived from `flights:last_scrape_at` (`null` when no scrape has succeeded). Verify: feature tests show `null` before any scrape and a non-negative integer after one.

## 5. Telescope

- [ ] 5.1 Install and enable Laravel Telescope storing into SQLite (file DB on a mounted volume, tables migrated by the entrypoint), gated by an env flag and enabled in this environment. Verify: `/telescope` responds in the running compose stack and records a sample request plus the WARN entry from a forced provider failure.

## 6. End-to-end verification & README

- [ ] 6.1 Run the full-stack smoke test on `docker compose up`: curl `GET /api/flights` with `origin=AGP`, `destination=MAD` and a future date pair (e.g. a few months out) twice — identical schema-valid responses, the second served from cache (no new upstream call); simulate provider failure (invalid API key) — `502` error JSON with a WARN logged; check `GET /health` reports a `lastScrapeAgeSeconds` under 60 after the scrape. Verify: all observed responses match `specs/flights-search` and `specs/health`.
- [ ] 6.2 Add a dedicated performance-baseline script (e.g., k6/wrk) committed to the repo: a warm-up request (cache miss, future date pair) fills the cache, then 100 concurrent keep-alive clients hammer the cached search for a fixed window (e.g., 30 s), reporting p50/p95/p99 and RPS. Verify: against the running compose stack on a multi-core host, the reported p95 is below 70 ms — if it misses, investigate Telescope's synchronous writes first, then `OCTANE_WORKERS` vs. available cores, and document findings (the bar is never lowered silently).
- [ ] 6.3 Write the English `README.md`: prerequisites, install, env var table (including `OCTANE_WORKERS`), run via compose, curl examples for both endpoints (with a future date pair, and a note on why: Kayak errors on past-date searches), how to run the performance-baseline script and its 70 ms target, and the explanations the brief demands (ScrapingBee choice, Redis cache design with the uniform 502 / no-stale policy and the typed WARN trail for alerting) plus known limitations (markup churn, free-tier limits, per-request JS-render latency). Verify: every documented command matches the repo (dry-run a fresh setup from the README steps).

## Workflow follow-up

- Commit work incrementally per task group (the brief requires a Git repository as part of the deliverable).
- Archive the change after the project's review requirements are satisfied.
- Verify the archived result.
