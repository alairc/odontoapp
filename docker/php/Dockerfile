# syntax=docker/dockerfile:1
#
# Backend image (ADR-0005): base -> dev -> ci -> prod.
# One image, several roles: app (php-fpm), horizon and scheduler only change the command.
# Build context: ./backend. Extra context "phpconf": ./docker/php.

ARG PHP_IMAGE=php:8.5.13-fpm-alpine3.24
ARG COMPOSER_IMAGE=composer:2.11.2

FROM ${COMPOSER_IMAGE} AS composer

# ---------------------------------------------------------------- base
FROM ${PHP_IMAGE} AS base

ARG PHPREDIS_VERSION=6.3.0

RUN apk add --no-cache icu-libs libpq libzip fcgi \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev linux-headers \
 && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql pgsql pcntl bcmath zip \
 && pecl install "redis-${PHPREDIS_VERSION}" \
 && docker-php-ext-enable redis \
 && apk del .build-deps \
 && rm -rf /tmp/pear

COPY --from=phpconf conf.d/base.ini /usr/local/etc/php/conf.d/zz-base.ini
COPY --from=phpconf fpm/zz-pool.conf /usr/local/etc/php-fpm.d/zz-pool.conf
COPY --from=phpconf bin/fpm-healthcheck /usr/local/bin/fpm-healthcheck

WORKDIR /var/www/html

HEALTHCHECK --interval=10s --timeout=3s --retries=5 CMD ["fpm-healthcheck"]

# ---------------------------------------------------------------- dev
FROM base AS dev

ARG UID=1000
ARG GID=1000
ARG PCOV_VERSION=1.0.12
ARG XDEBUG_VERSION=3.5.3

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
 && pecl install "pcov-${PCOV_VERSION}" "xdebug-${XDEBUG_VERSION}" \
 && docker-php-ext-enable pcov xdebug \
 && apk del .build-deps \
 && rm -rf /tmp/pear \
 && apk add --no-cache git unzip

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=phpconf conf.d/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

# Host UID/GID, so files created in the bind mount belong to the developer.
RUN (getent group "${GID}" >/dev/null || addgroup -g "${GID}" app) \
 && adduser -D -u "${UID}" -G "$(getent group "${GID}" | cut -d: -f1)" -h /home/app app \
 && chown app /var/www/html

ENV COMPOSER_HOME=/home/app/.composer
USER app

# ---------------------------------------------------------------- ci
FROM dev AS ci

COPY --chown=app composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY --chown=app . .
RUN composer dump-autoload --optimize

# ---------------------------------------------------------------- prod
FROM base AS prod

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=phpconf conf.d/prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY --from=phpconf bin/entrypoint-prod /usr/local/bin/entrypoint-prod

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && rm /usr/bin/composer

USER www-data
ENTRYPOINT ["entrypoint-prod"]
CMD ["php-fpm"]
