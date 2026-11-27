# syntax=docker/dockerfile:1

# FrankenPHP ships PHP 8.5 together with the Caddy web server and the
# FrankenPHP SAPI Octane uses. The tag is pinned to the PHP minor version so
# the runtime stays reproducible.
FROM dunglas/frankenphp:1-php8.5

LABEL org.opencontainers.image.title="kayak-flights-api"

# Composer is needed both at build time (dependency install) and at boot time
# (the entrypoint installs dependencies when the source is bind-mounted).
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# pcntl: worker signal handling expected by Octane.
# redis: the phpredis client used by Laravel's Redis cache store.
# zip: lets Composer unpack dist archives during the image build.
RUN install-php-extensions \
        pcntl \
        redis \
        zip \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# OPcache is the single most important runtime setting for the cache-hit
# latency target. FrankenPHP runs application workers through the CLI SAPI, so
# opcache.enable_cli=1 is mandatory (it is off by default upstream).
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /app

# Dependency layer: copied first so application source edits do not invalidate
# the Composer cache during local builds.
COPY composer.json composer.lock ./
RUN composer install \
        --no-interaction \
        --prefer-dist \
        --no-dev \
        --no-scripts \
        --no-autoloader

COPY . .

RUN composer install \
        --no-interaction \
        --prefer-dist \
        --no-dev \
        --optimize-autoloader \
    && php artisan package:discover --ansi

# Writable paths required by Laravel at runtime. The SQLite file backs
# Telescope; the scraping-probes directory holds dev-only provider captures.
RUN mkdir -p \
        storage/app/scraping-probes \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        database \
    && touch database/database.sqlite \
    && chown -R www-data:www-data storage bootstrap/cache database

COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

EXPOSE 8000

ENTRYPOINT ["app-entrypoint"]
CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000"]
