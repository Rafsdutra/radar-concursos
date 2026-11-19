# syntax=docker/dockerfile:1.7
# Imagem única usada por app (php-fpm), horizon, scheduler e reverb.
FROM php:8.5-fpm-bookworm AS base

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

# Front-end (Vite) compilado numa etapa só com Node; as variáveis VITE_* entram no bundle.
FROM node:26-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
ARG VITE_APP_NAME="Radar de Concursos"
ARG VITE_REVERB_APP_KEY=""
ARG VITE_REVERB_HOST=""
ARG VITE_REVERB_PORT="443"
ARG VITE_REVERB_SCHEME="https"
ENV VITE_APP_NAME=$VITE_APP_NAME VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME
RUN npm run build

# Produção: código + vendor sem dev + assets; opcache sem checar timestamps (código imutável).
FROM base AS prod
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
 && rm -f public/hot \
 && mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && (php artisan storage:link || true)
USER www-data

# Nginx de produção com os arquivos públicos (assets, sw.js, ícones) embutidos.
FROM nginx:1.30-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=prod /var/www/html/public /var/www/html/public
