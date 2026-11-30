# Spec Delta

## Purpose

Serves normalized Kayak flight results for a route and date pair through a scraping-proxy provider, with a 1-hour server-side response cache and uniform upstream-failure handling.

## ADDED Requirements

### Requirement: Flight search endpoint
The system SHALL expose `GET /api/flights` taking the required parameters `origin`, `destination`, `departure_date` and `return_date` exclusively via query string, and respond with the normalized flights JSON for that search. Both dates SHALL be today or in the future, and `return_date` SHALL NOT be earlier than `departure_date`. No path-parameter form SHALL be offered.

#### Scenario: Successful search
- **WHEN** a client calls `GET /api/flights` with `origin=AGP`, `destination=MAD` and future dates for `departure_date` and `return_date`, and an upstream response is available
- **THEN** the API responds `200` with a JSON body whose top-level key `flights` is an array of flight objects

#### Scenario: Missing required parameter
- **WHEN** a client calls `GET /api/flights` without `return_date`
- **THEN** the API responds `422` with a JSON body identifying the missing parameter, and no upstream scrape is attempted

#### Scenario: Invalid date format
- **WHEN** a client calls `GET /api/flights` with `departure_date=12-01-2026`
- **THEN** the API responds `422` with a JSON body identifying the invalid parameter

#### Scenario: Past dates rejected
- **WHEN** a client calls `GET /api/flights` with a `departure_date` in the past
- **THEN** the API responds `422` with a JSON body identifying the invalid parameter, and no upstream scrape is attempted

#### Scenario: Return date before departure date
- **WHEN** a client calls `GET /api/flights` with a `return_date` earlier than `departure_date`
- **THEN** the API responds `422` with a JSON body identifying `return_date` as invalid, and no upstream scrape is attempted

#### Scenario: Invalid airport code
- **WHEN** a client calls `GET /api/flights` with `origin=MALAGA`
- **THEN** the API responds `422` with a JSON body identifying the invalid parameter

#### Scenario: Path parameters are not offered
- **WHEN** a client calls a path-parameter form such as `GET /api/flights/AGP-MAD/2027-03-12/2027-03-15` instead of using the query string
- **THEN** the API responds `404` and no upstream scrape is attempted

### Requirement: Normalized flight response schema
The system SHALL normalize every flight to the fixed schema: numeric `price`, `currency` (ISO 4217 alpha-3), `origin` and `destination` objects with `code` and `city`, `departure` and `arrival` as ISO 8601 datetime strings, integer `durationInMinutes`, integer `stopCount`, `flightNumber` (string or null), and `marketingCarrier` / `operatingCarrier` objects with `code` and `name`.

#### Scenario: Flight object structure
- **WHEN** the endpoint returns one or more flights
- **THEN** each flight object contains all schema fields with the types listed above, and `departure` / `arrival` are valid ISO 8601 timestamps

#### Scenario: Round-trip legs in one list
- **WHEN** the search covers a round trip (`departure_date` and `return_date` present)
- **THEN** the `flights` array includes both outbound and return legs, each normalized with its own `origin` and `destination`

#### Scenario: Unknown flight number
- **WHEN** the upstream page does not expose a flight number for a given flight
- **THEN** that flight's `flightNumber` is `null` while all other fields remain populated

### Requirement: Scraping through a proxy provider
The system SHALL fetch Kayak's results page exclusively through the configured scraping-proxy provider and SHALL NOT call Kayak directly. Provider selection, endpoint and credentials SHALL come from environment configuration.

#### Scenario: Fetch via provider
- **WHEN** a cache miss requires fresh upstream HTML
- **THEN** the results page is requested through the proxy provider configured via environment variables

#### Scenario: Provider not configured
- **WHEN** the provider credentials are missing from the environment and a cache-miss request arrives
- **THEN** the API responds `500` with a JSON error body and does not attempt any direct call to Kayak

### Requirement: One-hour response cache
The system SHALL cache each search response, keyed by `origin`, `destination`, `departure_date` and `return_date`, for 3600 seconds. Within that window, requests with the same parameters SHALL be served from cache without any upstream call; the first request after expiry SHALL trigger a fresh scrape that replaces the cached entry.

#### Scenario: Repeat request within TTL
- **WHEN** two identical requests arrive within the cache window
- **THEN** both receive the same flight JSON and the upstream provider is called exactly once

#### Scenario: Different parameters cached separately
- **WHEN** a request with different parameter values arrives while another parameter set is already cached
- **THEN** it is treated as a separate cache entry and triggers its own upstream scrape on miss

#### Scenario: Request after expiry
- **WHEN** a request arrives more than 3600 seconds after its cache entry was stored
- **THEN** the API performs a fresh scrape, updates the cached entry, and returns the fresh response

### Requirement: Cache-hit performance baseline
The system SHALL ship a committed performance-baseline script that measures the served-from-cache search under 100 concurrent keep-alive clients over a fixed window and reports p50/p95/p99 and RPS. The baseline SHALL be run against the shipped stack and its findings documented. A 95th-percentile response time below 80 ms is the reference target for a dedicated multi-core host, not a pass/fail gate that every host must meet.

#### Scenario: Baseline script measures the cached search
- **WHEN** a first request has populated the cache for a search and 100 concurrent clients then re-request that same search continuously over a fixed window, using keep-alive connections
- **THEN** the script reports p50/p95/p99 and RPS for those requests and every measured response is the cached JSON

#### Scenario: Baseline findings are documented
- **WHEN** the baseline has been run on the available host
- **THEN** the measured percentiles and the environment that produced them are documented, together with the reference target and whether that host reached it

### Requirement: Provider request retries
When a provider request fails with an error attributable to the provider — HTTP 5xx, rate limiting, transport errors or timeouts — the system SHALL retry it up to two times, making at most three attempts in total, before treating the search as failed. Failures attributable to the project's own configuration and other non-retryable 4xx responses SHALL NOT be retried. Retries SHALL be driven by the HTTP client's built-in retry policy rather than a bespoke retry loop.

#### Scenario: Transient provider error recovers
- **WHEN** the first attempt fails with a provider 5xx error and a subsequent attempt succeeds
- **THEN** the client receives the successful flights response and no provider-failure WARN is emitted

#### Scenario: Retries exhausted
- **WHEN** every attempt fails with a provider-attributable error
- **THEN** the search is treated as failed and the provider received exactly three requests for it

#### Scenario: No retry for project-side configuration errors
- **WHEN** the provider rejects the request because of missing or invalid project-side credentials
- **THEN** the request fails immediately without any retry

#### Scenario: No retry for other 4xx responses
- **WHEN** the provider answers a request with a non-retryable 4xx status such as `401`
- **THEN** the request fails immediately after that single attempt

### Requirement: Upstream failure handling
On a cache miss or expired entry, when the provider cannot yield any usable flight results after the retry attempts allowed for that failure — timeout, HTTP 4xx/5xx, network error, or HTML from which no complete flight card can be parsed — the system SHALL respond `502` with a JSON error body and emit one typed final WARN log entry with structured context suitable for building provider-failure alerts. The system SHALL NOT serve an expired or partial response as an alternative.

#### Scenario: Provider timeout
- **WHEN** a cache-miss request is made and the provider does not answer within the configured timeout on every attempt
- **THEN** the API responds `502` with an error JSON such as `{"error":{"code":"scraping_provider_failure","message":"..."}}` and a final WARN log entry typed as a provider failure is emitted

#### Scenario: Provider HTTP error
- **WHEN** a cache-miss request fails with a 4xx or 5xx provider error on every attempt made for it
- **THEN** the API responds `502` with an error JSON and a final WARN log entry typed as a provider failure is emitted

#### Scenario: Unparseable upstream HTML
- **WHEN** the provider returns a page that is blocked, contains no flight results, or yields no usable flight card at all
- **THEN** the API responds `502` with an error JSON and a final WARN log entry typed as a provider failure is emitted

#### Scenario: Non-flight result card
- **WHEN** the results page mixes valid flight cards with a non-flight result such as a train card
- **THEN** the non-flight card is skipped and the API responds `200` with the flights parsed from the remaining valid cards

#### Scenario: Incomplete flight card
- **WHEN** some result cards lack a required field other than `flightNumber`
- **THEN** those cards are skipped; if at least one complete flight card remains, the API responds `200` with those flights, and only a page with no usable flight cards is treated as a provider failure

#### Scenario: Expired cache with failed re-scrape
- **WHEN** a cache entry has expired and the fresh scrape fails on every attempt
- **THEN** the API responds `502` with an error JSON instead of serving the expired response, and a final WARN log entry is emitted

### Requirement: Search lifecycle INFO logging
The system SHALL emit structured INFO entries for cache hits, cache misses and successful scrapes: `flights.cache_hit` and `flights.cache_miss` carry the cache key; `flights.scrape_succeeded` carries the cache key, the normalized flight count and the scrape duration in milliseconds.

#### Scenario: Cache hit and miss are visible
- **WHEN** a search is served from cache and another one misses it
- **THEN** the logs contain one INFO `flights.cache_hit` and one INFO `flights.cache_miss` with their cache keys

#### Scenario: Successful scrape is visible
- **WHEN** a cache miss is scraped and parsed successfully
- **THEN** the logs contain one INFO `flights.scrape_succeeded` with the flight count and duration

### Requirement: Retry WARN logging
The system SHALL emit one WARN `flights.provider_request_retry` per retry attempt, carrying the attempt number, maximum attempts, target URL and the previous failure's message and HTTP status.

#### Scenario: Retry attempt is visible
- **WHEN** a provider attempt fails with a retryable error and the adapter schedules another attempt
- **THEN** the logs contain a WARN `flights.provider_request_retry` with the attempt number and the previous HTTP status

#### Scenario: Successful search without retries leaves no WARN
- **WHEN** a search succeeds on its first provider attempt
- **THEN** no WARN entry is emitted for that search

### Requirement: Failure WARN logging
The system SHALL emit one final WARN `SCRAPING_PROVIDER_FAILURE` for provider-side failures, carrying search parameters, provider, reason, exception type, human-readable message, HTTP status, attempts and latency. It SHALL emit one WARN `SCRAPING_PROVIDER_CONFIGURATION` for project-side configuration failures. No log entry SHALL contain the provider API key.

#### Scenario: Final failure carries its cause
- **WHEN** a provider failure reaches the API response
- **THEN** the final WARN message is `SCRAPING_PROVIDER_FAILURE: <cause>` and its context also contains the exception type and human-readable message (for example, which required field could not be parsed)

#### Scenario: Configuration failure is visible
- **WHEN** the provider credentials are missing
- **THEN** the API responds `500` and the logs contain a WARN `SCRAPING_PROVIDER_CONFIGURATION: <cause>` with its reason and message

#### Scenario: Cause is visible in message-only viewers
- **WHEN** a failure WARN is displayed by a viewer that renders only the log message
- **THEN** the message begins with its event code and appends the human-readable cause

#### Scenario: Secrets are not logged
- **WHEN** any search lifecycle entry is written
- **THEN** it does not contain the provider API key
