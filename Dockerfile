# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Stage 1: PHP dependencies (composer)
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

# ---------------------------------------------------------------------------
# Stage 2: Frontend assets (npm / Vite)
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund

COPY resources ./resources
COPY vite.config.js ./
RUN NODE_ENV=production npm run build

# ---------------------------------------------------------------------------
# Stage 3: Runtime image — PHP 8.4 required (composer.lock pins Symfony to >=8.4.1)
# ---------------------------------------------------------------------------
FROM php:8.4-cli

# System deps + PHP extensions required by Laravel and Woob.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        git \
        gnupg \
        gpgv \
        python3 \
        python3-venv \
        supervisor \
        unzip \
        libzip-dev \
        libicu-dev \
        libonig-dev \
    && docker-php-ext-install \
        pdo_mysql \
        bcmath \
        zip \
        intl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Woob and the optional dependencies recommended for its modules. Keep the
# Python environment isolated from the system and expose the unified 3.x CLI.
RUN python3 -m venv /opt/woob \
    && /opt/woob/bin/pip install --no-cache-dir \
        woob==3.7 \
        prettytable \
        python-jose \
        feedparser \
        selenium \
        geopy \
        cryptography \
        pycryptodome \
        xlrd \
        cloudscraper \
        chompjs \
        jwt \
        openai \
    && ln -s /opt/woob/bin/woob /usr/local/bin/woob

# Composer binary.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy application source.
COPY . .

# Copy built dependencies and assets from the earlier stages.
COPY --from=vendor  /app/vendor  ./vendor
COPY --from=assets  /app/public/build ./public/build

# Regenerate the Composer autoloader in the app context so package discovery
# (e.g. Laravel's package:discover) runs against the final source tree.
RUN composer dump-autoload --no-dev --optimize --no-interaction

# Make framework directories writable and create a persistent data volume.
RUN mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rw storage bootstrap/cache

# Default configuration overridable at run time (see README "Docker" section).
#
# SESSION_SECURE_COOKIE / SESSION_ENCRYPT default to true: the session cookie
# is only sent over https and the session payload is encrypted at rest.
# Override SESSION_SECURE_COOKIE=false if you intentionally serve the app
# over plain http (discouraged).
#
# TRUSTED_PROXIES: set to the IP/CIDR list of your reverse proxy (comma
# separated, or "*") so X-Forwarded-Proto/Host are honored when terminating
# TLS in front of the container. Unset (default) trusts no proxy headers.
#
# Set APP_URL to your public https:// URL when serving over https: in
# production, Laravel then forces https for all generated URLs.
#
# APP_CURRENCY: ISO currency code for money formatting and symbols
# (USD => $, EUR => €, GBP => £). Override at runtime with -e APP_CURRENCY=EUR.
#
# Woob uses the unified 3.x CLI. Its HOME is on the persistent volume so the
# www-data user can download modules and optionally keep its own backends file.
ENV HOME=/data \
    WOOB_BINARY=woob \
    APP_NAME=Eagle \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_URL=http://localhost \
    APP_CURRENCY=USD \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/data/eagle.sqlite \
    SESSION_DRIVER=file \
    SESSION_SECURE_COOKIE=true \
    SESSION_ENCRYPT=true \
    CACHE_STORE=file \
    QUEUE_CONNECTION=database \
    MAIL_MAILER=log

# Persistent SQLite, uploads, and Woob modules/configuration live on this volume.
VOLUME ["/data"]

EXPOSE 8080

COPY docker/supervisord.conf /etc/eagle-supervisord.conf
COPY --chown=www-data:www-data docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh && mkdir -p /data && chown www-data:www-data /data

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -fsS http://localhost:8080/ > /dev/null || exit 1

USER www-data

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]