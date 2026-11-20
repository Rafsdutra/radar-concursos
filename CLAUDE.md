# Radar de Concursos

Especificação completa: `docs/especificacao.md` (entrega em fases; Fases 1 a 6 concluídas).

## Coleta (regras não negociáveis)
- Nunca contornar captcha/desafio anti-bot nem robots.txt: a fonte é desativada com o motivo.
- Toda requisição de coleta passa pelo `PoliteHttpClient`; testes de adapter usam fixtures salvas
  em `tests/Fixtures/` com `Http::preventStrayRequests()`.

## Ambiente
- O host **não** tem PHP/Composer. Todo comando PHP roda no container:
  `docker compose run --rm -T app <comando>` (ex.: `php artisan ...`, `./vendor/bin/pest`).
- Node roda no host (`npm run lint|type-check|build`) ou no serviço `vite` (perfil dev).
- Postgres exposto no host na porta 54320 (a 5432 está ocupada na máquina).
- Nesta máquina `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0`: depois de editar PHP, rode
  `docker compose restart app horizon` (senão o app/worker usa o código antigo).
- Rebuild da imagem: confira a linha "naming to" no output; `tail -1` já escondeu um build quebrado.

## Armadilhas conhecidas
- Autoridade dos dados (fonte < edital < manual) em `field_authority`: o merge e o `CargoSynchronizer`
  checam `DataAuthority::canOverwrite`; código novo que grava campos de concurso/cargo deve respeitar isso.
- Composer neste Windows: unzip estoura o tempo padrão; use `-e COMPOSER_PROCESS_TIMEOUT=2400`.
- Não use `env_file` no Compose: variáveis em `$_SERVER` vencem o `<env force>` do PHPUnit
  e os testes acabariam rodando no banco de desenvolvimento.
- `Model::shouldBeStrict()` está ativo fora de produção: as factories precisam declarar
  as colunas que o código lê (ex.: colunas de 2FA do User).
- Busca textual: coluna gerada `concursos.search` (config `pt_unaccent`), alimentada por
  `search_text`; use `f_unaccent()` (IMMUTABLE) em índices, nunca `unaccent()` direto.
- O filtro por cargo tem duas implementações (Domain\Filtering\CargoFilter em PHP,
  Infrastructure\Persistence\ConcursoListingQuery em SQL): mudou uma, mude a outra; o teste de
  paridade acusa divergência.

## Arquitetura (ver README → Arquitetura)
- Domain puro; Application = casos de uso + portas (sem facades/helpers globais); Infrastructure
  implementa as portas; Http/Console só chamam casos de uso. `tests/Unit/ArchitectureTest.php` falha
  se uma camada usar o que não deve.
- Controllers finos: FormRequest para validar, serviço da Application para regras/consultas
  (Concursos/, Dashboard/, Filtering/...), Presenter para o formato da página. Exceções da Application
  são traduzidas em `bootstrap/app.php` (sem try/catch no controller).
- Nova dependência externa num caso de uso = nova porta em `Application/Contracts` + implementação em
  `Infrastructure` + binding no `ArchitectureServiceProvider`.
- Estilo PER-CS (Pint preset "per") com strict_types obrigatório.
- Cuidado ao gerar PHP via `printf`/`sed` no Git Bash: `\E`, `\M` etc. viram escapes. Use o Write.

## E2E e deploy
- E2E: `npm run build && npm run test:e2e` (Playwright sobe o container `radar-e2e` na porta 8001 com o
  banco `radar_e2e`). Use `php -S` com o router do Laravel, não `artisan serve` (que não repassa DB_DATABASE).
- Produção: `docker-compose.prod.yml` (Caddy + imagens `prod`/`web`). Deploy automático: push na `main` que
  passa no CI roda o job `deploy` (envia para o `radar.git` da VM e roda `scripts/deploy.sh`). Não faça
  `git push producao` + `deploy.sh` à mão junto com um push na `main`: os dois deploys correm ao mesmo tempo.
  O portão da chave do CI (`scripts/ci-ssh-gate.sh`) fica instalado em `~/bin/radar-ci-gate` na VM; mudou, reinstale.
- UI em PrimeVue 4 (MIT) com `@primeuix/themes` 2.x. Não atualizar para o PrimeVue 5: ele traz verificação de
  licença paga (`@primeui/license-manager`, aviso "Invalid PrimeUI License").

## Qualidade (antes de concluir qualquer mudança)
- `./vendor/bin/pint --test`, `./vendor/bin/phpstan analyse --memory-limit=1G`, `./vendor/bin/pest`
- `npm run lint && npm run type-check && npm run format:check`
