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

FROM php:8.4-cli AS woob

ARG WOOB_COMMIT=851379c4
ARG GECKODRIVER_VERSION=0.37.1

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        gnupg \
        gpgv \
        patch \
        python3 \
        python3-venv \
    && rm -rf /var/lib/apt/lists/*

COPY docker/patches/bp-timeouts.patch docker/tests/bp_polling_test.py docker/tests/bp_import_test.py docker/tests/bp_login_fallback_test.py /tmp/
COPY docker/patches/woob-selenium.patch /tmp/woob-selenium.patch
COPY docker/patches/woob-module-paths.patch /tmp/woob-module-paths.patch
COPY docker/tests/woob_module_paths_test.py /tmp/woob_module_paths_test.py

RUN curl -fsSL "https://gitlab.com/woob/woob/-/archive/${WOOB_COMMIT}/woob-${WOOB_COMMIT}.tar.gz" -o /tmp/woob.tar.gz \
    && echo '41a91794acc3bf530815f40109c3b6c7d77955d18b685880882be2758ea88935  /tmp/woob.tar.gz' | sha256sum -c - \
    && mkdir -p /tmp/woob-src /opt/woob-dev-modules \
    && tar -xzf /tmp/woob.tar.gz -C /tmp/woob-src --strip-components=1 \
    && patch -d /tmp/woob-src -p1 < /tmp/bp-timeouts.patch \
    && patch -d /tmp/woob-src -p1 < /tmp/woob-selenium.patch \
    && patch -d /tmp/woob-src -p1 < /tmp/woob-module-paths.patch \
    && PYTHONPYCACHEPREFIX=/tmp/woob-pycache python3 -m py_compile /tmp/woob-src/modules/bp/browser.py /tmp/woob-src/modules/bp/pages/login.py \
    && python3 /tmp/bp_polling_test.py /tmp/woob-src/modules/bp/pages/login.py \
    && cp -a /tmp/woob-src/modules/bp /tmp/woob-src/modules/linebourse /opt/woob-dev-modules/ \
    && python3 -m venv /opt/woob \
    && /opt/woob/bin/pip install --no-cache-dir \
        /tmp/woob-src \
        prettytable \
        python-jose \
        feedparser \
        selenium==4.55.0 \
        pdfminer.six==20260107 \
        geopy \
        cryptography \
        pycryptodome \
        xlrd \
        cloudscraper \
        chompjs \
        jwt \
        openai \
    && mkdir -p /tmp/woob-build/.config/woob /opt/woob-data/woob/keyrings \
    && printf 'https://updates.woob.tech/stable/main/\nfile:///opt/woob-dev-modules\n' > /tmp/woob-build/.config/woob/sources.list \
    && curl -fsSL "https://updates.woob.tech/stable/main/trusted.gpg" -o /tmp/woob-trusted.gpg \
    && cp /tmp/woob-trusted.gpg /opt/woob-data/woob/keyrings/https___updates_woob_tech_stable_main_.gpg \
    && echo 'a1755b379793ff4922a7bfb5f566c019205f805b96f3420aee95938cd0d1634a  /opt/woob-data/woob/keyrings/https___updates_woob_tech_stable_main_.gpg' | sha256sum -c - \
    && printf '%s' '202103171007' > /opt/woob-data/woob/keyrings/https___updates_woob_tech_stable_main_.version \
    && env HOME=/tmp/woob-build WOOB_DATADIR=/opt/woob-data/woob /opt/woob/bin/woob config update < /dev/null \
    && env HOME=/tmp/woob-build WOOB_DATADIR=/opt/woob-data/woob /opt/woob/bin/woob config info bp \
    && /opt/woob/bin/python /tmp/bp_import_test.py /opt/woob-dev-modules \
    && /opt/woob/bin/python /tmp/bp_login_fallback_test.py /opt/woob-dev-modules \
    && /opt/woob/bin/python /tmp/woob_module_paths_test.py \
    && curl -fsSL "https://github.com/mozilla/geckodriver/releases/download/v${GECKODRIVER_VERSION}/geckodriver-v${GECKODRIVER_VERSION}-linux64.tar.gz" -o /tmp/geckodriver.tar.gz \
    && echo 'e815130ea95983e162ae91843b48d3a3ce991735635fce83a647afde21e09f7e  /tmp/geckodriver.tar.gz' | sha256sum -c - \
    && tar -xzf /tmp/geckodriver.tar.gz -C /usr/local/bin \
    && rm -rf /tmp/woob-src /tmp/woob-build /tmp/woob-pycache /tmp/woob.tar.gz /tmp/woob-trusted.gpg /tmp/geckodriver.tar.gz /tmp/bp-timeouts.patch /tmp/woob-selenium.patch /tmp/woob-module-paths.patch /tmp/bp_polling_test.py /tmp/bp_import_test.py /tmp/bp_login_fallback_test.py /tmp/woob_module_paths_test.py

# ---------------------------------------------------------------------------
# Stage 4: Runtime image — PHP 8.4 required (composer.lock pins Symfony to >=8.4.1)
# ---------------------------------------------------------------------------
FROM php:8.4-cli

# System deps + PHP extensions required by Laravel and Woob.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        firefox-esr \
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

COPY --from=woob /opt/woob /opt/woob
COPY --from=woob --chown=www-data:www-data /opt/woob-dev-modules /opt/woob-dev-modules
COPY --from=woob --chown=www-data:www-data /opt/woob-data /opt/woob-data
COPY --from=woob /opt/woob/bin/woob /usr/local/bin/woob
COPY --from=woob /usr/local/bin/geckodriver /usr/local/bin/geckodriver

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
# www-data user can keep configuration and session data between restarts.
ENV HOME=/data \
    WOOB_BINARY=woob \
    WOOB_DATADIR=/opt/woob-data/woob \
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

# Persistent SQLite, uploads, and Woob configuration live on this volume.
VOLUME ["/data"]

EXPOSE 8080

COPY docker/supervisord.conf /etc/eagle-supervisord.conf
COPY --chown=www-data:www-data docker/tests/woob_selenium_test.py /tmp/woob_selenium_test.py
COPY --chown=www-data:www-data docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh && mkdir -p /data && chown www-data:www-data /data

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -fsS http://localhost:8080/ > /dev/null || exit 1

USER www-data

RUN /opt/woob/bin/python /tmp/woob_selenium_test.py && rm /tmp/woob_selenium_test.py

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]