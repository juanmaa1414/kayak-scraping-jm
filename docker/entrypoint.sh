#!/usr/bin/env bash
#
# Container entrypoint: make the source tree runnable, prepare storage, apply
# migrations, then hand over to the command from the Dockerfile CMD (Octane).
set -euo pipefail

cd /app

# ---------------------------------------------------------------------------
# Environment
# ---------------------------------------------------------------------------
if [ ! -f .env ]; then
    cp .env.example .env
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

# ---------------------------------------------------------------------------
# Dependencies
# ---------------------------------------------------------------------------
composer_install_flags=(
    --no-interaction
    --prefer-dist
    --optimize-autoloader
)

if [ "${APP_ENV:-production}" = "production" ]; then
    composer_install_flags+=(--no-dev)
fi

composer install "${composer_install_flags[@]}"

# ---------------------------------------------------------------------------
# Storage & database
# ---------------------------------------------------------------------------
mkdir -p \
    storage/app/scraping-probes \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Telescope stores into SQLite; creating the file keeps migrations from
# failing on a fresh volume.
touch database/database.sqlite

php artisan migrate --force --no-interaction

# ---------------------------------------------------------------------------
# Start the requested process (Octane by default)
# ---------------------------------------------------------------------------
exec "$@"
