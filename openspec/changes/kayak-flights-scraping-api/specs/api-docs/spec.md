# Spec Delta

## Purpose

Publishes the OpenAPI specification and interactive documentation for the API endpoints, generated from controller annotations.

## ADDED Requirements

### Requirement: Interactive API documentation
The system SHALL expose an interactive Swagger UI generated from OpenAPI annotations for `GET /api/flights` and `GET /health`, and SHALL expose the raw OpenAPI document as JSON. The document SHALL describe the required query parameters and the documented response status codes for each endpoint.

#### Scenario: Swagger UI is available
- **WHEN** a client requests the documentation UI route
- **THEN** the system responds `200` with the interactive Swagger UI

#### Scenario: OpenAPI document describes the endpoints
- **WHEN** the documentation is generated
- **THEN** the OpenAPI JSON contains `/api/flights` with its four query parameters and the `200`, `422`, `500` and `502` responses, and `/health` with its `200` response

#### Scenario: Documentation regenerates in local development
- **WHEN** the local development stack serves the documentation with automatic regeneration enabled
- **THEN** the document reflects the current OpenAPI annotations without a separate manual generation step
