#!/usr/bin/env sh
# Deploy/atualização na VPS: ./scripts/deploy.sh
# Requer .env de produção preenchido (ver README → Deploy).
set -eu

COMPOSE="docker compose -f docker-compose.prod.yml --env-file .env"

git pull --ff-only
$COMPOSE build
$COMPOSE up -d postgres redis
$COMPOSE run --rm app php artisan migrate --force
# Fontes do sources.json: cria as novas e atualiza nome/adapter/URL das existentes
# (ativa, frequência e config, que o admin controla pelo painel, ficam como estão).
$COMPOSE run --rm app php artisan db:seed --class=SourceSeeder --force
# Sem config:cache: o .env é montado em runtime e cada container o lê ao iniciar.
$COMPOSE up -d --remove-orphans
# Workers pegam o código novo
$COMPOSE exec -T horizon php artisan horizon:terminate || true
$COMPOSE ps
