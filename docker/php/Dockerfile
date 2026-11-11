# syntax=docker/dockerfile:1.7
# Imagem única usada por app (php-fpm), horizon, scheduler e reverb.
FROM php:8.4-fpm-bookworm AS base

ARG UID=1000
ARG GID=1000
# Chromium só é necessário para fontes que exigem JS (Browsershot). Desligado por padrão
# para manter a imagem leve numa VPS pequena.
ARG INSTALL_CHROMIUM=false

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    TZ=America/Sao_Paulo \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=1

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      git unzip curl ca-certificates tzdata poppler-utils postgresql-client \
 && install-php-extensions pdo_pgsql pgsql redis intl gd zip pcntl bcmath opcache exif \
 && if [ "$INSTALL_CHROMIUM" = "true" ]; then \
      apt-get install -y --no-install-recommends chromium nodejs npm fonts-liberation \
      && npm install -g puppeteer@23 --ignore-scripts; \
    fi \
 && rm -rf /var/lib/apt/lists/*

RUN groupmod -o -g ${GID} www-data && usermod -o -u ${UID} -g www-data www-data

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

FROM base AS dev
RUN install-php-extensions pcov
USER www-data

FROM base AS prod
COPY --chown=www-data:www-data . .
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
 && php artisan storage:link || true
USER www-data
