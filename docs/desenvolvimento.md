# Desenvolvimento

[← README](../README.md)

## Setup (desenvolvimento)

Pré-requisito: Docker. PHP e Composer **não** precisam estar instalados no host.

```bash
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose --profile dev up -d         # app, nginx, horizon, scheduler, reverb, postgres, redis + mailpit, vite
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan webpush:vapid        # chaves do push (grava no .env)
docker compose exec app php artisan concursos:backfill   # busca inicial (15–20 min, com rate limit)
```

- App: http://localhost:8000. O admin é criado a partir de `ADMIN_EMAIL`/`ADMIN_PASSWORD`;
  se a senha ficar vazia, o seeder gera uma e a mostra uma única vez no console.
- Mailpit: http://localhost:8025 · Horizon: http://localhost:8000/horizon (somente admin)
- Postgres no host: `localhost:54320` (`DB_EXPOSED_PORT`)

No Windows (Docker Desktop), o bind mount é lento: deixe `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0` no `.env`
(requisições ~15x mais rápidas) e rode `docker compose restart app horizon` depois de editar código PHP.
A alternativa definitiva é manter o projeto dentro do sistema de arquivos do WSL2.

Se o container não conseguir escrever nos arquivos montados, rode:
`docker compose run --rm -u root app chown -R 1000:1000 /var/www/html`.

## Qualidade

```bash
docker compose run --rm app ./vendor/bin/pest          # usa o banco radar_testing
docker compose run --rm app ./vendor/bin/phpstan analyse --memory-limit=1G
docker compose run --rm app ./vendor/bin/pint
npm run lint && npm run type-check && npm run format:check
```

### Testes E2E (Playwright)

```bash
npx playwright install chromium   # uma vez
npm run build                     # o E2E usa os assets compilados
npm run test:e2e
```

O Playwright sobe o app num container (`radar-e2e`, porta 8001) com um banco próprio, `radar_e2e`,
recriado e semeado pelo `E2eSeeder` a cada execução (usuário `e2e@radar.test` e admin
`e2e-admin@radar.test`, senha `E2E_PASSWORD`, padrão `e2e-senha-de-teste`, só de teste). Cobre login, listagem
(abas, prioridade, busca na URL), detalhe (favoritar, status pessoal), calendário, preferências de
notificação, revisão (admin) e a navegação no celular (Pixel 7). Em um banco criado antes desta fase:
`docker compose exec postgres createdb -U radar radar_e2e`.

O CI (`.github/workflows/ci.yml`) roda tudo isso, o build do front e o E2E; num push na `main` em que tudo
passa, o job `deploy` publica em produção (ver [Deploy e operação](deploy.md)). Estilo: **PER-CS** (sucessor do
PSR-12) via Pint, `declare(strict_types=1)` obrigatório; análise estática com Larastan nível 6.

## Performance

- Índices nas consultas quentes: FTS (`search`, GIN), `pg_trgm` em títulos/cargos, chaves estrangeiras,
  datas do calendário, não lidas do sininho (índice parcial) e a ordenação padrão da listagem.
- Contagens caras (abas da listagem e números do início) ficam em cache (`CountCache`) com versão por escopo:
  a coleta/revisão/reclassificação invalida as de todos; favoritar/descartar, só as do usuário. TTL de 5 min
  como rede de segurança.

## Capturas de tela do README

As imagens de `docs/img/` saem do ambiente de desenvolvimento, com um usuário de demonstração
(o e-mail aparece no menu lateral):

```bash
npm run build
DEMO_EMAIL=demo@... DEMO_PASSWORD=... node scripts/screenshots.mjs   # padrão: http://localhost:8000
```
