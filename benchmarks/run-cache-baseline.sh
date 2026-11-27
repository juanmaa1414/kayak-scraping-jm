#!/usr/bin/env bash
#
# Runs the cache-hit performance baseline with Telescope temporarily disabled.
#
# Telescope writes synchronously to SQLite on every request; leaving it on
# during the load phase measures the observability tool, not the API's cache
# path. The script restores the previous Telescope setting when it exits,
# including on failure or Ctrl-C.
set -euo pipefail

cd "$(dirname "$0")/.."

COMPOSE="docker compose"
K6_IMAGE="${K6_IMAGE:-grafana/k6:latest}"
BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
FLUSH_CACHE="${FLUSH_CACHE:-true}"

read_telescope_default() {
    if [ -n "${TELESCOPE_ENABLED:-}" ]; then
        printf '%s' "$TELESCOPE_ENABLED"
        return
    fi

    local value
    value="$(grep -E '^TELESCOPE_ENABLED=' .env 2>/dev/null | tail -1 | cut -d= -f2- || true)"

    if [ -z "$value" ]; then
        printf 'true'
        return
    fi

    printf '%s' "$value"
}

wait_for_app() {
    local container
    container="$($COMPOSE ps -q app)"

    if [ -z "$container" ]; then
        echo "The app service is not running." >&2
        return 1
    fi

    for _ in $(seq 1 60); do
        local status
        status="$(docker inspect --format '{{.State.Health.Status}}' "$container" 2>/dev/null || echo starting)"

        if [ "$status" = "healthy" ]; then
            return 0
        fi

        sleep 2
    done

    echo "The app service did not become healthy in time." >&2
    return 1
}

restore_telescope() {
    local original="$1"

    echo "Restoring Telescope (TELESCOPE_ENABLED=${original})..."
    TELESCOPE_ENABLED="$original" $COMPOSE up -d --force-recreate app >/dev/null
    wait_for_app
    echo "Telescope restored."
}

ORIGINAL_TELESCOPE="$(read_telescope_default)"
trap 'restore_telescope "$ORIGINAL_TELESCOPE"' EXIT

echo "Disabling Telescope for the benchmark..."
TELESCOPE_ENABLED=false $COMPOSE up -d --force-recreate app >/dev/null
wait_for_app

if [ "$FLUSH_CACHE" = "true" ]; then
    echo "Flushing the Redis cache so the warm-up is a cache miss..."
    $COMPOSE exec -T redis redis-cli FLUSHALL >/dev/null
fi

echo "Running the 100-VU cache-hit baseline..."
docker run --rm --network host -i \
    -e BASE_URL="$BASE_URL" \
    "$K6_IMAGE" run --quiet - \
    < benchmarks/k6/flights-cache.js

echo "Done. Telescope is being restored."
