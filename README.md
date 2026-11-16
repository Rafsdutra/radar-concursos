# Radar de Concursos

Coleta concursos públicos (PR, SC, RS e MA), filtra os cargos de interesse e avisa sobre
novidades no app, por push (PWA) e por e-mail.

**Stack:** Laravel 13 (PHP 8.4) · Inertia + Vue 3 + TypeScript · PrimeVue 4 + Tailwind 4 ·
PostgreSQL 16 (FTS `pt_unaccent` + `pg_trgm`) · Redis + Horizon · Reverb · Docker Compose.

## Status das fases

| Fase | Conteúdo | Status |
|---|---|---|
| 1 | Fundação: Docker, auth + 2FA, schema, seeds, CI | ✅ |
| 2 | Coleta MVP: adapters, normalização, dedup, backfill | ✅ |
| 3 | Dashboard MVP: listagem, detalhe, favoritos, perfis de filtro | ✅ |
| 4 | Alertas (database, e-mail, Web Push, Reverb) | ✅ |
| 5 | Mais fontes, PDF, LLM, health check, calendário | ✅ |
| 6 | Polimento, E2E, deploy | ✅ |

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

O CI (`.github/workflows/ci.yml`) roda tudo isso, o build do front e o E2E. Estilo: **PER-CS** (sucessor do
PSR-12) via Pint, `declare(strict_types=1)` obrigatório; análise estática com Larastan nível 6.

## Push (Web Push / VAPID)

1. Gere as chaves: `php artisan webpush:vapid` (grava `VAPID_PUBLIC_KEY` e `VAPID_PRIVATE_KEY` no `.env`).
   Use um par diferente em produção; trocar as chaves invalida as inscrições (cada aparelho ativa de novo).
2. Defina `VAPID_SUBJECT=mailto:seu-email`.
3. O navegador só libera push em HTTPS (ou `localhost`). Para testar num celular antes do deploy, use um
   túnel HTTPS (ex.: `cloudflared tunnel --url http://localhost:8000`) e ajuste `APP_URL`.
4. No celular: Android/Chrome direto; iPhone (iOS 16.4+) só com o Radar adicionado à Tela de Início.
   Em **Notificações → Preferências**, "Ativar push" e "Enviar teste".

## Deploy (produção)

Uma VPS pequena (2 vCPU / 2–4 GB) com Docker dá conta (x86 ou ARM). Tudo sobe com `docker-compose.prod.yml`:

| Serviço | Papel |
|---|---|
| `caddy` | HTTPS automático (Let's Encrypt) em 80/443; repassa `/app/*` ao Reverb (WebSockets) |
| `web` | nginx com os assets compilados embutidos na imagem |
| `app` | PHP-FPM com o código e o `vendor` dentro da imagem (sem bind mount) |
| `horizon` / `scheduler` / `reverb` | filas, agendamento e tempo real (mesma imagem do `app`) |
| `postgres` / `redis` | sem portas públicas |
| `backup` | `pg_dump` diário em `storage/backups/` (mantém 14 dias) |
| `offsite` | opcional (perfil `offsite`): copia os dumps para fora do servidor com rclone |

### Opção gratuita: Oracle Cloud "Always Free" + DuckDNS

Custo zero: VM ARM da Oracle (até 4 vCPU / 24 GB, sem prazo), endereço `*.duckdns.org` com HTTPS
(exigido pelo push), e-mail pelo SMTP do Gmail, monitoramento no UptimeRobot/Healthchecks.io.

**1. Conta e VM (painel da Oracle)**
1. Crie a conta em cloud.oracle.com ("Start for free"). Escolha a *home region* **Brazil East (São Paulo)**:
   ela não muda depois e os recursos grátis só existem nela. O cartão é só verificação.
2. No seu computador, gere uma chave SSH se ainda não tiver: `ssh-keygen -t ed25519`.
3. **Compute → Instances → Create instance**:
   - *Image*: Canonical Ubuntu 24.04. *Shape*: Ampere **VM.Standard.A1.Flex**, 4 OCPU e 24 GB
     (se der "out of capacity", tente 2 OCPU/12 GB ou outro horário).
   - *Networking*: crie uma VCN nova com sub-rede pública e "Assign a public IPv4 address".
   - *SSH keys*: cole a chave **pública** (`~/.ssh/id_ed25519.pub`).
   - *Boot volume*: até 200 GB entram no grátis (100 GB sobram).
4. **Networking → Virtual cloud networks → (sua VCN) → Subnet → Default Security List → Add Ingress Rules**,
   origem `0.0.0.0/0`: TCP 80, TCP 443 e UDP 443. A porta vai em **Destination Port Range**; deixe
   *Source Port Range* vazio (com a porta no campo de origem, a coluna *Allows* mostra "ports: All" e o
   Let's Encrypt falha com "Timeout during connect").
5. Para a Oracle não recuperar a VM por ociosidade, considere converter a conta para *Pay As You Go*
   (continua sem custo dentro dos limites Always Free).

**2. Endereço (DuckDNS)**: entre em duckdns.org, crie um subdomínio (ex.: `meu-radar`) e preencha o IP
público da VM. O IP fica o mesmo enquanto a VM existir; se recriá-la, atualize lá.

**3. Servidor**

```bash
ssh ubuntu@IP_DA_VM
# enviar o código (sem GitHub): no servidor, crie um repositório vazio...
git init --bare -b main ~/radar.git
#   ...e no SEU computador: git remote add producao ubuntu@IP_DA_VM:radar.git && git push producao main
git clone ~/radar.git ~/radar && cd ~/radar      # (ou git clone de um repositório privado)
sudo bash scripts/provision.sh                    # firewall, Docker, swap, atualizações; depois saia e entre de novo
cd ~/radar && ./scripts/init-env.sh               # gera o .env (domínio, e-mail, segredos, chaves do push)
                                                  # (libera leitura ao UID 1000 do container; o "ubuntu" da Oracle é 1001)
nano .env                                         # MAIL_PASSWORD = senha de app do Gmail, SEM espaços
COMPOSE="docker compose -f docker-compose.prod.yml --env-file .env"
$COMPOSE build                                    # ~10–15 min na primeira vez
$COMPOSE run --rm app php artisan migrate --seed --force   # mostra a senha do admin UMA vez
$COMPOSE up -d
$COMPOSE run --rm app php artisan concursos:backfill --queue
```

Abra `https://meu-radar.duckdns.org`, entre como admin e, em cada celular, **Notificações → Preferências →
Ativar push** (no iPhone, antes adicione o Radar à Tela de Início).

**4. Monitoramento (grátis)**
- **UptimeRobot**: monitor HTTP em `https://<domínio>/up` (avisa se o site cair).
- **Healthchecks.io**: crie um check com período de 10 min e tolerância de 15 min, cole a URL de ping em
  `HEALTHCHECK_PING_URL` no `.env` e rode `$COMPOSE up -d --force-recreate scheduler`. Sem ping = agendador
  parado (o ping vai junto da rodada de coleta a cada 10 min).

**5. Backup fora do servidor (opcional)**: crie um bucket privado `radar-backups` em Object Storage, gere uma
*Customer secret key* (menu do perfil), copie `docker/rclone/rclone.conf.example` para
`docker/rclone/rclone.conf`, preencha e ative com `COMPOSE_PROFILES=offsite` no `.env` + `$COMPOSE up -d`.
O serviço `offsite` envia os dumps diários e mantém 30 dias no destino (qualquer remote do rclone serve).

### Atualizações e manutenção

- Publicar: `git push producao main` no seu computador e `./scripts/deploy.sh` no servidor (pull, build,
  migrate, sobe e reinicia os workers do Horizon).
- Restaurar um backup: `pg_restore -h localhost -U radar -d radar --clean storage/backups/radar-AAAA-MM-DD.dump`
  (dentro do container `postgres`).
- O DNS precisa apontar para a VM antes de subir o Caddy (ele emite o certificado na hora).

Observações:
- As variáveis `VITE_REVERB_*` entram no bundle no build: mudou o domínio, rode o build de novo.
- `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0` já vem na imagem de produção (código imutável).
- Os editais e o conteúdo bruto coletado ficam no volume `storage` (crescem com o tempo).

## Performance

- Índices nas consultas quentes: FTS (`search`, GIN), `pg_trgm` em títulos/cargos, chaves estrangeiras,
  datas do calendário, não lidas do sininho (índice parcial) e a ordenação padrão da listagem.
- Contagens caras (abas da listagem e números do início) ficam em cache (`CountCache`) com versão por escopo:
  a coleta/revisão/reclassificação invalida as de todos; favoritar/descartar, só as do usuário. TTL de 5 min
  como rede de segurança.

## Arquitetura

Arquitetura em camadas pragmática, inspirada na Clean Architecture: domínio puro, casos de uso na
`Application` e portas para tudo que sai do processo (HTTP, PDF, IA, filas, push, relógio). O Eloquent é o
modelo de persistência dos casos de uso; consultas complexas ou específicas do Postgres ficam em objetos de
consulta na infraestrutura, atrás de uma porta. O porquê e o custo dessa escolha estão no
[ADR 0001](docs/adr/0001-arquitetura-em-camadas-pragmatica.md) (PT/EN).

```
app/
├── Domain/            regras puras (só PHP, intl e Carbon) — sem Laravel
│   ├── Enums/         máquina de estados do concurso, escolaridade, formação, canais...
│   ├── Filtering/     FilterCriteria, CargoFilter (avalia CargoFacts/ConcursoFacts)
│   ├── Concursos/     StatusResolver, Fingerprint, TitleSignals, Changes/ (regras de mudança),
│   │                  Dedup/ (política de duplicatas), Bancas/ (identificação da banca)
│   └── Normalization/ parsers de salário, datas, escolaridade, órgão, TI, formação
├── Application/       casos de uso + portas
│   ├── Contracts/     portas: ConcursoSearch, InterestCriteriaRepository, TransactionRunner, Mutex,
│   │                  JobScheduler, Geography, BancaCatalog, DuplicateCandidateFinder, DocumentFetcher,
│   │                  StructuredExtractor/BatchStructuredExtractor (IA), LlmSwitch; leituras:
│   │                  ReviewQueueQuery, CalendarSource, LlmQueue
│   ├── Collection/    RunSource, ProcessCollectedConcurso (+ Pipeline/ com uma etapa por classe),
│   │                  ManageSources, SourceQueries, SourceHealthEvaluator; Contracts/ (SourceAdapter, AdapterResolver) e DTO/
│   ├── Concursos/     ConcursoClassifier, ChangeRecorder, StatusRefresher, ReclassifyConcursos;
│   │                  leituras: ListConcursos, GetConcursoDetail, ListingFilterOptions
│   ├── Dashboard/     GetDashboard
│   ├── Geography/     SearchMunicipios, MunicipioRef
│   ├── Filtering/     CriteriaResolver, ManageFilterProfiles, UpdateInterestCriteria; leituras:
│   │                  ListFilterProfiles, CriteriaMatchCounter, CriteriaOptions, GetInterestCriteria
│   ├── Tracking/      UpdateTracking, TrackingLookup
│   └── Users/         ProvisionUserDefaults
├── Infrastructure/    implementações das portas
│   ├── Persistence/   objetos de consulta (ConcursoListingQuery, EloquentReviewQueueQuery,
│   │                  EloquentCalendarSource, EloquentLlmQueue), repositórios, transações (advisory lock)
│   ├── Documents/     leitura de PDF, parsers de edital, Anthropic (prompt, chamada e lote)
│   ├── Sources/       adapters (PCI, Concursos no Brasil, Querido Diário), PoliteHttpClient, extração
│   ├── Queue/         QueueJobScheduler
│   └── Support/       SystemClock (PSR-20), CacheMutex
├── Models/            Eloquent (persistência)
├── Http/              entrega: Controllers finos, Requests/ (FormRequest: validação + conversão
│                      para DTO/critérios), Presenters/ (formato das páginas Inertia)
├── Console/ Jobs/     entrega: chamam casos de uso
└── Providers/ArchitectureServiceProvider.php   composição: liga cada porta à implementação
```

**Regras (verificadas em `tests/Unit/ArchitectureTest.php`):**

- `Domain` não usa Laravel, Eloquent, helpers globais nem outras camadas; classes finais.
- `Application` não usa `Infrastructure`, `Http`/`Console`/`Jobs`, facades nem helpers globais
  (`now()`, `config()`...): recebe tudo por injeção (relógio PSR-20, logger PSR-3, portas).
- `Http`/`Console` não acessam `Infrastructure` nem `DB` diretamente.
- Controllers são finos: recebem um `FormRequest` (nada de `IlluminateHttpRequest`/`validate()` inline),
  o usuário via `#[CurrentUser]`, chamam um caso de uso (escrita) ou serviço de leitura da Application
  e entregam o resultado a um Presenter. Não consultam o banco nem as portas diretamente.
- Erros de regra de negócio não têm try/catch nos controllers: `BusinessRuleViolation` vira flash
  "error" (ou 422 em JSON) e `NotFound` vira 404, em `bootstrap/app.php`.
- Portas são interfaces; a implementação é escolhida só no `ArchitectureServiceProvider`.

**SOLID na prática:**

- *SRP:* o pipeline de coleta é uma classe por etapa (normalizar, deduplicar, mesclar, cargos,
  procedência, mudanças); a fonte separa execução (`RunSource`), saúde (`SourceHealthTracker`) e
  "precisa baixar de novo?" (`ListingChangeGate`).
- *OCP:* nova fonte = novo `SourceAdapter`; novo tipo de mudança = nova `ChangeRule`.
- *LSP/ISP:* capacidades opcionais de adapter em interfaces próprias (`ReportsCoverage`, `ReportsListingErrors`).
- *DIP:* casos de uso dependem de portas (`TransactionRunner`, `Mutex`, `JobScheduler`, `ConcursoSearch`...).

**PSRs:** PSR-1 e PER-CS/PSR-12 (estilo, via Pint), PSR-4 (autoload), PSR-3 (`LoggerInterface` injetado),
PSR-16 (cache via contrato `Cache\Repository`, que estende `Psr\SimpleCache`), PSR-20 (`ClockInterface`).
PSR-7/15/17 (mensagens HTTP) ficam a cargo do framework na entrada; nas requisições de coleta usamos o
cliente HTTP do Laravel na infraestrutura, por causa do `Http::fake()` nos testes.

```
database/seeders/  seeds idempotentes + data/ (municípios do IBGE, bancas, fontes)
docker/            Dockerfile PHP, nginx, init do Postgres
resources/js/      Vue + TS (Pages, Layouts, Components, composables)
```

Bancas e fontes iniciais ficam em `database/seeders/data/*.json`. O seed só cria o que
não existe, então edições feitas pelo painel são preservadas.

## Coleta

| Fonte | Tipo | Observações |
|---|---|---|
| PCI Concursos | agregador | listagem regional + texto da notícia; links de edital ficam atrás de captcha e não são coletados |
| Concursos no Brasil | agregador | inclui previstos e federais com vagas na UF |
| Querido Diário | diário oficial | API v1 (`api.queridodiario.org.br`); cobertura parcial registrada por coleta; registros com baixa confiança |
| JC Concursos | — | desativada: páginas atrás de desafio anti-bot (Cloudflare) |
| Objetiva Concursos | banca (RS) | listagem de inscrições abertas/em andamento; editais em PDF (anexos-r2.selecao.net.br) |
| Fundação La Salle | banca (RS) | listagem pela API REST do WordPress; só concursos modificados nos últimos 150 dias |
| Fundação Sousândrade | banca (MA) | cards da página inicial + publicações (PDF) de cada concurso |
| Fundatec, Instituto AOCP | — | desativadas: desafio anti-bot (AWS WAF / Cloudflare) |
| Legalle | — | desativada: robots.txt proíbe a coleta |
| FEPESE, IESES, NC-UFPR | — | desativadas: sem resposta / listagem por JavaScript / adapter pendente |

Pipeline de cada item: `listagem → detalhe → normalização → deduplicação → merge → cargos →
filtro por cargo → fontes/documentos → eventos (mudanças) → versão`.

- **Educação na coleta:** User-Agent identificável (`SCRAPER_USER_AGENT`, `SCRAPER_CONTACT`), robots.txt
  respeitado (fonte proibida é desativada com o motivo), 1 requisição a cada 3–5 s por domínio
  (compartilhado entre workers), retries com backoff, ETag/Last-Modified, conteúdo bruto em
  `storage/app/raw/`. Desafios anti-bot nunca são contornados: a fonte é desativada.
- **Isolamento:** cada fonte roda no seu job (`RunSourceJob`, fila `scraping`); erro num item não para
  a coleta e erro numa fonte não afeta as outras. Tudo fica em `source_runs` (Admin → Fontes).
- **Retomável:** itens cuja linha da listagem não mudou são pulados; rodar o backfill de novo continua
  de onde parou. `--force` baixa tudo de novo.
- **Salário:** quando a fonte só informa a faixa do concurso, ela vira um teto: cargo com teto abaixo
  do mínimo é descartado; acima, vai para "salário desconhecido" (e para a fila de revisão).

Comandos:

```bash
php artisan concursos:backfill [--source=pci-concursos] [--uf=PR --uf=SC] [--force] [--limit=10] [--queue]
php artisan sources:run pci-concursos [--sync] [--force]
php artisan sources:dispatch-due [--daily|--recheck]   # usado pelo scheduler
php artisan concursos:refresh-status                    # transições por data (diário)
php artisan concursos:reclassify                        # reaplica os critérios após mudá-los
```

Agendamento: agregadores a cada 3 h, diários oficiais às 7h30, reverificação dos concursos ativos às 5h,
status por data às 0h10 e limpeza de snapshots semanal.

### Editais (PDF)

Os links de edital e retificação citados pelas fontes viram `documents`. A fila de documentos
(`ProcessDocumentsJob`, a cada 15 min e logo após cada coleta) baixa o PDF pelo mesmo cliente educado,
extrai o texto com `pdftotext -layout` (reserva: `smalot/pdfparser`) e lê por regras o quadro de cargos
(vagas, cadastro reserva, escolaridade, vencimento, carga horária), o cronograma (inscrições e prova),
as taxas e o nº do edital (`EditalTextParser`). Dois modelos de quadro são reconhecidos: o com "R$" no fim
da linha (La Salle e similares) e o com coluna CHS, vencimento e taxa sem "R$" (Objetiva; `ChsTableParser`,
que lida com nomes em várias linhas, células centralizadas e sub-linhas de lotação como "ESF"/"Microárea").

- **Autoridade dos dados:** fonte < edital < revisão manual (`concursos/cargos.field_authority`). Uma
  coleta posterior nunca sobrescreve o que veio do edital, nem o que foi corrigido à mão.
- **Retificação:** documento novo de retificação, ou edital substituído (hash diferente), gera evento
  e alerta para quem favoritou. Editais de concursos ativos são reverificados toda semana.
- **PDF escaneado / robots.txt:** o documento fica só com o link e o motivo (`documents.error`); com a IA
  ligada, o PDF escaneado vai para a leitura do PDF pela IA.
- **IA (opcional):** com `LLM_EXTRACTION_ENABLED=true` e `ANTHROPIC_API_KEY`, editais em que a leitura por
  regras deixou lacunas entram na fila da IA (`documents.llm_status`). O `llm:submit` (de hora em hora) envia a
  fila num lote da Message Batches API (metade do preço; `LLM_MODEL`, padrão `claude-opus-5-5`, saída JSON
  restrita por schema) e o `llm:collect` (a cada 10 min) busca os lotes terminados.
  - **Entrada:** o PDF original quando não há texto (escaneado) ou o quadro de cargos não foi lido e o arquivo
    cabe em `LLM_PDF_MAX_BYTES`; senão o texto, cortado em `LLM_MAX_INPUT_CHARS` (aparece na sugestão).
  - **Aplicação automática** (`ReconcileExtraction`): campo vazio ou vindo só do agregador → a IA preenche;
    igual ao lido do edital → concordância; diferente do lido do edital → **divergência** (fica na Revisão, com
    as duas versões lado a lado); revisão manual nunca é tocada. Cargos casam pelo nome ou pelo nome contido sem
    ambiguidade ("Desenvolvimento Sistemas" ↔ "Técnico em Desenvolvimento de Sistemas", adotando o nome mais
    completo, ou o da IA quando o das regras traz sobras do rodapé como "Contador*²"). Cargo que só a IA achou entra se as regras não leram nenhum ou leram ≤ 1/4 do que a IA leu (aí os
    cargos das regras que não casaram saem); senão é divergência. Sem divergências, a sugestão já sai aplicada.
  - Ordem da fila (backfill e lote): inscrições abertas com prazo mais curto, edital publicado, previstos,
    encerrados; provas já realizadas por último.
  - **Interruptor:** em Admin → Revisão o admin liga/desliga a IA sem mexer no `.env` (tabela `settings`,
    chave `llm_enabled`, ligado por padrão). Desligado, nada é enviado à API; os editais com lacunas continuam
    entrando na fila e saem quando religar. Só aparece disponível com `LLM_EXTRACTION_ENABLED=true` e a chave.
  - Limites: `LLM_DAILY_LIMIT` documentos/dia (lote + chamadas na hora), `LLM_BATCH_SIZE` por lote.
    `php artisan documents:llm {id}` lê um edital na hora (preço cheio), para testar.
  - `php artisan llm:backfill` põe na fila os editais já processados de concursos ativos que seguem "a confirmar".
  - `php artisan llm:reapply [id]` reconcilia de novo as sugestões pendentes com o resultado da IA já guardado
    (sem custo de API), depois de melhorar as regras.

```bash
php artisan documents:process [--id=12] [--limit=20]   # pendentes (ou um documento, forçando)
php artisan documents:recheck [--days=7]               # volta editais de concursos ativos para a fila
php artisan sources:health                             # fontes ativas sem sucesso há 24 h → admin
```

### Como criar um adapter

1. Crie uma classe em `app/Infrastructure/Sources/Adapters` implementando `SourceAdapter`
   (`App\Application\Collection\Contracts`) ou estendendo `AbstractHtmlAdapter`: `fetchListing()` devolve `RawItem`s, `fetchDetail()` devolve um `RawConcurso`,
   `health()` um `SourceHealth`. Use sempre `PoliteHttpClient` para requisições.
2. Para texto de notícia, use `NewsTextExtractor` (cargos, faixa salarial, datas, taxa, nº do edital).
   Para bancas, estenda `AbstractBancaAdapter`: liste as publicações (PDF) e deixe a fila de documentos
   ler o edital.
3. Lance `SkipItemException` para itens que não são abertura de concurso.
4. Salve páginas reais em `tests/Fixtures/` e teste o parse sem rede (`Http::preventStrayRequests()`).
5. Verifique robots.txt e termos de uso e registre a fonte em `database/seeders/data/sources.json`
   (campo `verificacao`).

## Dashboard

- **Início:** números do perfil padrão (novos em 24 h/7 dias, inscrições abertas, prazos da semana, salário a confirmar,
  favoritos), próximos prazos, favoritos e compatíveis por UF.
- **Concursos:** abas *Compatíveis* (todos os critérios do perfil), *Salário a confirmar* (o resto bate, mas o salário do
  cargo não foi identificado) e *Todos*. Filtros e ordenação ficam na URL (dá para salvar/compartilhar o link).
- **Detalhe:** cargos com o resultado do filtro, datas, links, linha do tempo de eventos, fontes e acompanhamento pessoal
  (favorito, interessado/inscrito/descartado, anotações). Descartados somem da listagem.
- **Perfis de filtro:** cada usuário tem um ou mais; o padrão vale para a listagem e o início. Prévia ao vivo do número de
  concursos ao editar.
- **Calendário:** abertura e fim das inscrições e provas do mês (compatíveis com o perfil, favoritos ou
  "inscrito"); grade no computador, lista por dia no celular. Cada concurso tem um `.ics` para a agenda.
- **Admin → Revisão:** fila dos concursos com extração incompleta (salário, formação, escolaridade, cargos
  ou baixa confiança), com o texto do edital ao lado. A correção manual tira o concurso da fila e nunca é
  sobrescrita. Também cadastra um concurso pela URL do edital e aplica/descarta sugestões do LLM.
- **Admin → Critérios globais:** definem `matches_filter`, a fila de revisão e o perfil inicial de novos usuários; salvar
  reclassifica tudo em fila.

O filtro por cargo existe em PHP (`CargoFilter`, usado na classificação) e em SQL (`ConcursoQuery`, usado na listagem);
`tests/Feature/Listing/ConcursoQueryParityTest.php` garante que os dois concordam.

## Alertas

- **Eventos → alertas** (`DispatchConcursoEvents`, a cada 5 min e logo após cada coleta com novidades):
  - *Novo concurso compatível* com algum perfil com alerta ligado (TI e Técnico em Enfermagem com destaque).
  - *Edital publicado* e *Inscrições abertas* (compatíveis ou favoritos).
  - *Alteração em favorito* (datas, prova, salário, vagas, retificação, status).
  - Um alerta por concurso e usuário por lote; eventos com mais de 48 h (`ALERTS_MAX_EVENT_AGE_HOURS`) são só marcados.
- **Lembretes** (08:00): prazo de inscrição para favoritos/interessados e prova para inscritos, nos dias escolhidos (padrão 7, 3, 1).
- **Falha em fonte:** admins são avisados na primeira falha da sequência ou quando a fonte é desativada.
- **Canais:** sininho (`database` + Reverb em tempo real), Web Push (PWA, VAPID) e e-mail. O e-mail pode sair na hora ou no
  resumo diário (no horário do usuário, padrão 07:00). Push no horário de silêncio é adiado até o fim do silêncio.
- **Idempotência:** `notification_deliveries.idempotency_key` = sha256(usuário|tipo|referência|canal), única.
- **Chaves VAPID:** `php artisan webpush:vapid` (grava no `.env`). No iPhone o push só funciona com a PWA na tela de início.
- **Comandos manuais:** `alerts:dispatch`, `alerts:reminders`, `alerts:digest --force`. Os e-mails de desenvolvimento
  aparecem no Mailpit (http://localhost:8025).
