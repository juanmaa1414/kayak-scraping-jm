# Proposal

## Why

This repo currently holds only the technical-test brief ("Test técnico – API de scraping y caché de vuelos") with no implementation. The deliverable is a REST API that serves Kayak flight results for a route/date pair, scraped through a market scraping-proxy provider (never hitting Kayak directly), normalized to a fixed JSON schema, and cached for 1 hour so repeat searches do not trigger upstream scrapes. This is the founding change: it creates the application from scratch.

## What Changes

- New **Laravel 13** application on **Octane (FrankenPHP flavor)** with **PHP 8.5**. PHP usage stays deliberately conservative: the modern runtime is leveraged through thorough type hints (strict types, typed properties/parameters/returns) and PHP attributes where they add declarative clarity — not a tour of everything else 8.5 offers.
- **`docker compose`** as the single way to run the stack: FrankenPHP/Octane app container + Redis container, so setup and management stay simple.
- **`GET /api/flights`** endpoint: parameters taken **only via query string** — `origin`, `destination`, `departure_date`, `return_date` — with no path-parameter alternative (mandatory decision); responds with the normalized flights JSON required by the brief.
- **Scraping via ScrapingBee** (`FlightsScrapingBeeAdapter`): the API never calls Kayak directly; the provider is configured only through environment variables (`SCRAPING_PROVIDER`, `SCRAPINGBEE_API_KEY`, …).
- **HTML→JSON parser** that normalizes Kayak's results page into the required schema (price, currency, airports with city names, ISO 8601 times, duration, stops, carriers; `flightNumber` is nullable by design).
- **Stored provider probes**: every exploratory call to the proxy during construction (PoC script/CLI, parser calibration) stores the returned HTML as a timestamped artifact — re-examining the page never re-hits the provider's free tier, and parser fixtures come from those stored outputs.
- **Future-dated searches**: Kayak errors on past-date searches (and the brief's canonical dates are past at build time), so searches, probes and documented examples use future dates, and the endpoint rejects past dates with `422`.
- **Redis-backed response cache** keyed by the four search params with a **1-hour TTL**; cache access through Laravel's `Cache` facade. Redis configured with `maxmemory 512mb`, `maxmemory-policy allkeys-lru`, `timeout 300`, default RDB persistence, and its data directory on a named volume so RDB copies survive container recreation.
- **Measurable performance baseline**: a committed script warms the cache with one request (the miss), then drives 100 concurrent cache-hit clients, reporting p50/p95/p99 and RPS. The baseline must be run and its findings documented; **p95 < 80 ms** is the reference target for a dedicated multi-core host — a host that cannot reach it records that outcome (investigating Telescope overhead first, worker count second), never silently.
- **Uniform failure policy with retries**: on cache miss (or expired cache) where the provider fails with a provider-attributable error (HTTP 5xx, rate limiting, transport/timeout), the request is retried twice — three attempts in total; once attempts are exhausted, or immediately for non-retryable failures (unparseable HTML, missing provider configuration), the API responds with a `502` error JSON and emits a **structured WARN log entry** (fixed event code + structured context on the application log) suitable for building provider-outage alerts later.
- **`GET /health`** endpoint: `status`, current `timestamp`, and age in seconds of the last successful scrape (when a cache entry exists).
- **OpenAPI/Swagger documentation** via `darkaonline/l5-swagger`: annotations on both HTTP controllers, an interactive Swagger UI and a raw OpenAPI JSON document.
- **Laravel Telescope** enabled and functional (request, exception, and log observation).
- **Broader Pest test suite**: response schema, cache behavior (two calls → one scrape), parser unit tests, provider-failure handling, and parameter validation.
- **README.md** (Spanish, per user decision: the deliverable answers the original Spanish brief) covering install, env configuration, how to run, curl examples, decisions (provider choice, cache design, stale-on-failure policy) and known limitations.
- **Git repository initialization** (the directory is not a git repo yet).

## Capabilities

### New Capabilities

- `flights-search`: Searching flights — the `GET /api/flights` contract, scraping-proxy integration, HTML→JSON normalization, Redis cache semantics, and provider-failure handling.
- `health`: Service health — `GET /health` returns service status, current timestamp, and the age of the last successful scrape.
- `api-docs`: API documentation — interactive Swagger UI and the raw OpenAPI document generated from controller annotations.

### Modified Capabilities

(none — greenfield project, no existing specs)

## Impact

- **New codebase**: Laravel 13 + Octane (FrankenPHP) application, Docker Compose files, Pest tests, README. No existing application code is modified (the repo is empty apart from the brief and OpenSpec scaffolding).
- **External services**: ScrapingBee API (credentials via env, free tier), Redis (in-compose).
- **Deliverable scope**: everything the brief requires — main endpoint, provider integration, parsing, 1-hour cache, error handling, health endpoint, tests, README — inside one Docker Compose stack.
