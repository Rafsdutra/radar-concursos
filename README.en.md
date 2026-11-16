# EditalRadar (Radar de Concursos)

[![CI](https://github.com/Rafsdutra/radar-concursos/actions/workflows/ci.yml/badge.svg)](https://github.com/Rafsdutra/radar-concursos/actions/workflows/ci.yml)

[Português](README.md) · **English**

Tracks Brazilian public-sector job exams (*concursos públicos*) in the South of Brazil and Maranhão, reads the
official notices (*editais*) in PDF, filters **by position** what matters to each person and sends alerts in the
app, via push (PWA) and by e-mail.

> The product is in Portuguese (it serves Brazilian job seekers); the code, tests and docs mix Portuguese
> domain terms with English. A short glossary is at the end.

![Matching contests list](docs/img/concursos.png)

## The problem

Information about a public exam is scattered: an aggregator announces it, the exam board publishes the notice as
a PDF, the official gazette records the authorisation and corrections arrive weeks later. Salary, education
level and openings for each position usually exist only in a table in the middle of the notice. Someone looking
for a job in a specific field ends up opening dozens of PDFs a week.

## What it does

- **Collects** from 6 sources (aggregators, exam boards and the Querido Diário official-gazette API), with
  cross-source deduplication and a history of every change.
- **Reads the notices** (PDF): the positions table (openings, education, salary, working hours), the schedule,
  fees and notice number. When the rule-based reading leaves gaps, an **AI (Claude, in batches)** fills them and
  the system reconciles both readings automatically.
- **Filters by position**, not by contest: profiles with minimum salary, education, field of study, states and
  priority areas. It separates what matches from what is still "to be confirmed".
- **Alerts** through an in-app bell (real time), Web Push and e-mail (instant or a daily digest): new matching
  contest, notice published, registration open, correction to a favourite, deadlines and exam dates.
- **Calendar** of registration periods and exams, with an `.ics` per contest.
- **Review (admin):** a queue of what extraction could not identify, with the notice text alongside, AI
  suggestions with highlighted disagreements and a switch to turn the AI on/off.

| Home | Contest detail |
|---|---|
| ![Home](docs/img/dashboard.png) | ![Detail](docs/img/concurso.png) |
| **Calendar** | **Review (admin)** |
| ![Calendar](docs/img/calendario.png) | ![Review](docs/img/revisao.png) |

<p align="center"><img src="docs/img/celular.png" alt="Mobile" width="260"> &nbsp;
<img src="docs/img/concursos-claro.png" alt="Light theme" width="560"></p>

## Stack

**Back end:** PHP 8.4, Laravel 13, PostgreSQL 16 (full-text search with `pt_unaccent` + `pg_trgm`), Redis,
Horizon (queues), Reverb (WebSockets), Anthropic API (Message Batches) · **Front end:** Inertia, Vue 3,
TypeScript, PrimeVue 4, Tailwind 4, PWA · **Infra:** Docker Compose, Caddy (automatic HTTPS), GitHub Actions;
running in production on an Oracle Cloud ARM VM.

## Technical decisions

**Data authority.** Every field remembers where it came from: aggregator < notice < manual review. A later
scrape never overwrites what was read from the notice, and nothing overwrites a manual correction. The rule
lives in one place (`DataAuthority::canOverwrite`) and applies both to contest merging and position syncing.

**Polite scraping.** Every request goes through a client that honours robots.txt, identifies itself in the
User-Agent, waits 3–5 s between requests to the same domain (shared across workers) and uses
ETag/Last-Modified. A source behind a captcha or anti-bot challenge is **disabled with the reason**, never
bypassed. Each source runs in isolation: a failing item does not stop the run, a failing source does not affect
the others.

**Reading notices: rules first, AI for the gaps.** Text comes from `pdftotext -layout`, and dedicated parsers
read the two most common positions-table layouts, tested against real notices in `tests/Fixtures`. Whatever the
rules cannot read goes to the AI:

- in **batches** (Message Batches API, half price), with JSON output constrained by a schema;
- the original PDF only when there is no text (scanned) or the table could not be read;
- a **reconciliation** step compares both readings: gaps are filled, agreement is recorded and disagreements go
  to human review with both versions side by side;
- a daily limit, a prioritised queue (open registration and nearest deadline first) and an admin switch.
  In a real run, 8 notices cost about US$ 1.36;
- **measured against a hand-checked answer key** (`llm:eval`, no API calls): on 10 notices and 306
  positions, the rules find 80% of the positions and the AI 100%. The measurement showed that reconciliation
  was losing positions only the AI read (96%); fixed by checking them against the notice text, it reaches
  100% on these notices ([evaluation](docs/avaliacao.md), in Portuguese, with method and limitations).

**Position filter in two places, with a parity test.** The same filter exists in PHP (classification, in the
domain) and in SQL (listing). A test guarantees both give the same result.

**No duplicate alerts.** Each delivery has an idempotency key (`sha256(user|type|reference|channel)`, unique in
the database); quiet hours postpone push; e-mail can go in a daily digest.

**Pragmatic layered architecture.** A pure domain (no Laravel), use cases in `Application` and ports for
everything that leaves the process (HTTP, PDF, AI, queues, push, clock). Complex queries live in query objects in
the infrastructure. Layer rules are enforced by a test (`tests/Unit/ArchitectureTest.php`). Why not strict
"Clean Architecture" is explained in [ADR 0001](docs/adr/0001-arquitetura-em-camadas-pragmatica.md#english).

```mermaid
flowchart LR
    F[Sources: aggregators,<br/>exam boards, gazette] -->|polite client| P[Scraping pipeline:<br/>normalise, dedupe,<br/>merge, version]
    P --> DB[(PostgreSQL)]
    P --> D[PDF notices]
    D -->|rules| DB
    D -->|gaps| IA[Batch AI] -->|reconciliation| DB
    DB --> E[Events] --> A[Alerts: bell,<br/>push, e-mail]
    DB --> UI[Vue + Inertia dashboard]
```

## Quality

- **438 tests** (Pest, 1,543 assertions, **86.7% coverage**, 85% minimum enforced in CI), including
  architecture tests and parsers tested against real saved notices and pages, with no network
  (`Http::preventStrayRequests()`).
- **Pure business rules** (data authority, position merging, deduplication) tested with case tables and
  mutation testing (`composer mutation`).
- **E2E** with Playwright (desktop and mobile).
- **Static analysis per layer:** Larastan level 6 for the app, 8 for `Application` and 10 (the maximum) for
  `Domain`; PER-CS style (Pint) with mandatory `strict_types`, ESLint, Prettier and `vue-tsc`.
- **Dependency security:** `composer audit` and `npm audit` in CI, updates via Dependabot.
- **CI** on GitHub Actions runs everything on every push.

## Running locally

Requirement: Docker.

```bash
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose --profile dev up -d
docker compose exec app php artisan migrate --seed   # prints the admin password once
docker compose exec app php artisan concursos:backfill
```

App at http://localhost:8000 · e-mails in Mailpit (http://localhost:8025). More in
[docs/desenvolvimento.md](docs/desenvolvimento.md) (Portuguese).

## Documentation (Portuguese)

| | |
|---|---|
| [Architecture](docs/arquitetura.md) | C4 diagrams, layers, ports, test-enforced rules, PSRs |
| [ADRs](docs/adr/) (PT/EN) | [0001](docs/adr/0001-arquitetura-em-camadas-pragmatica.md#english) pragmatic layers · [0002](docs/adr/0002-autoridade-dos-dados.md#english) data authority · [0003](docs/adr/0003-eventos-como-outbox.md#english) events as an outbox · [0004](docs/adr/0004-deduplicacao-entre-fontes.md#english) deduplication · [0005](docs/adr/0005-leitura-de-editais-regras-e-ia.md#english) notices: rules + AI |
| [Scraping, notices and AI](docs/coleta.md) | sources, pipeline, PDF reading, AI and how to write an adapter |
| [Reading evaluation](docs/avaliacao.md) | rules × AI × reconciled against an answer key: method, results, limits |
| [Features](docs/funcionalidades.md) | dashboard, filters, calendar, review and alerts |
| [Development](docs/desenvolvimento.md) | environment, tests, E2E, performance |
| [Deployment](docs/deploy.md) | Docker in production, free Oracle Cloud, backups, push |
| [Specification](docs/especificacao.md) | original specification, delivered in 6 phases |

## How it was built

Built with Claude Code as a pair programmer, from the specification in
[docs/especificacao.md](docs/especificacao.md). Product and architecture decisions, code review and running it in
production are mine. The conventions the agent follows are in [CLAUDE.md](CLAUDE.md).

## Glossary

| Term | Meaning |
|---|---|
| concurso | public-sector job exam |
| edital | official notice with the rules, positions and schedule |
| cargo | position offered in a contest |
| banca | exam board that runs the contest |
| a confirmar | matches the profile except for data not yet identified (usually salary) |
| retificação | correction to a published notice |

## License

[MIT](LICENSE)
