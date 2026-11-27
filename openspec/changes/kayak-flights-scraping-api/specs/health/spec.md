# Spec Delta

## Purpose

Reports minimal service health: liveness, the current server time, and how fresh the last successful scrape is, so operators can check the service without triggering a search.

## ADDED Requirements

### Requirement: Health endpoint
The system SHALL expose `GET /health` responding `200` with JSON containing `status` set to `ok`, `timestamp` as the current ISO 8601 time, and `lastScrapeAgeSeconds` as the age in seconds of the most recent successful scrape, or `null` when no scrape has succeeded yet.

#### Scenario: Healthy service
- **WHEN** a client calls `GET /health`
- **THEN** the API responds `200` with `status` set to `ok` and `timestamp` set to the current time in ISO 8601 format

#### Scenario: No scrape yet
- **WHEN** no search has been successfully scraped and cached yet
- **THEN** the health response reports `lastScrapeAgeSeconds` as `null`

#### Scenario: Recent scrape
- **WHEN** a search succeeded less than 60 seconds ago
- **THEN** the health response reports `lastScrapeAgeSeconds` as a non-negative integer below 60
