# syntax=docker/dockerfile:1.7
#
# TicketOS backend image (PHP 8.4 FPM, Alpine).
#
# Base: serversideup/php — the official PHP image plus the extensions
# Laravel needs (pdo_mysql, redis, pcntl, opcache, zip, sodium, ...), a
# hardened FPM config and health-check helpers. Pinned by digest so builds
# are reproducible; bump deliberately (see docs/adr/0008-local-environment.md).
#
# Targets:
#   development  code is bind-mounted; vendor installed on first start
#   production   self-contained image with optimized autoloader, no dev deps

ARG PHP_BASE_IMAGE=serversideup/php:8.4-fpm-alpine@sha256:c98d902998856d86f8bf6c9af1e502e40976ba92dec00e88bb7a8e05863387a8

FROM ${PHP_BASE_IMAGE} AS base

ENV APP_BASE_DIR=/var/www/html \
    PHP_DATE_TIMEZONE=UTC \
    PHP_MEMORY_LIMIT=256M \
    PHP_POST_MAX_SIZE=20M \
    PHP_UPLOAD_MAX_FILE_SIZE=20M \
    PHP_EXPOSE_PHP=Off \
    # We run migrations explicitly; never on container start.
    AUTORUN_ENABLED=false \
    LOG_OUTPUT_LEVEL=warn

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
FROM base AS development

USER root

# Match the container user to the host user on Linux hosts so bind-mounted
# files stay writable (Docker Desktop on macOS handles this transparently).
ARG USER_ID=1000
ARG GROUP_ID=1000
RUN if [ "${USER_ID}" != "0" ]; then \
      docker-php-serversideup-set-id www-data "${USER_ID}:${GROUP_ID}" && \
      docker-php-serversideup-set-file-permissions --owner "${USER_ID}:${GROUP_ID}" --service fpm; \
    fi

ENV PHP_OPCACHE_ENABLE=0 \
    PHP_DISPLAY_ERRORS=Off

COPY --chmod=755 infra/docker/php/entrypoint.d/60-ticketos-dev.sh /etc/entrypoint.d/60-ticketos-dev.sh

USER www-data

# ---------------------------------------------------------------------------
FROM base AS production

ENV PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0

USER www-data

COPY --chown=www-data:www-data backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist

COPY --chown=www-data:www-data backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && php artisan package:discover --ansi \
    && rm -f .env
