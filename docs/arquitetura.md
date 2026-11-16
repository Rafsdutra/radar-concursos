# Arquitetura

[← README](../README.md)

## Arquitetura

Arquitetura em camadas pragmática, inspirada na Clean Architecture: domínio puro, casos de uso na
`Application` e portas para tudo que sai do processo (HTTP, PDF, IA, filas, push, relógio). O Eloquent é o
modelo de persistência dos casos de uso; consultas complexas ou específicas do Postgres ficam em objetos de
consulta na infraestrutura, atrás de uma porta. O porquê e o custo dessa escolha estão no
[ADR 0001](adr/0001-arquitetura-em-camadas-pragmatica.md) (PT/EN).

### Contexto (C4, nível 1)

```mermaid
flowchart LR
    U([Candidato]) -->|perfis, favoritos, calendário| R[EditalRadar]
    A([Admin]) -->|revisão, fontes, IA liga/desliga| R
    R -->|coleta educada: robots.txt, 3–5 s por domínio| F[Agregadores e bancas]
    R -->|API pública| Q[Querido Diário]
    R -->|editais com lacunas, em lote| AN[Anthropic API]
    R -->|Web Push| WP[Serviços de push dos navegadores]
    R -->|alertas e resumo diário| M[SMTP]
```

### Containers (C4, nível 2) — `docker-compose.prod.yml`

```mermaid
flowchart TB
    B([Navegador / PWA]) -->|HTTPS| C[Caddy<br/>TLS automático]
    C --> W[web: nginx<br/>assets do Vite]
    C -->|WebSocket| RV[reverb<br/>sininho em tempo real]
    W -->|FastCGI| APP[app: PHP-FPM<br/>Laravel + Inertia]
    APP --> PG[(PostgreSQL 16<br/>FTS pt_unaccent + pg_trgm)]
    APP --> RD[(Redis<br/>filas, cache, locks)]
    S[scheduler<br/>schedule:work] -->|enfileira| RD
    H[horizon<br/>workers] --> RD
    H --> PG
    H -->|coleta, PDFs, IA, alertas| EXT[serviços externos]
    H -->|broadcast| RV
    BK[backup<br/>pg_dump diário, 14 dias] --> PG
```

O que roda em cada worker do Horizon: coleta das fontes (a cada 10 min, conforme a frequência de cada uma),
leitura de editais (15 min), envio e coleta dos lotes da IA (de hora em hora / 10 min), despacho de alertas
a partir do outbox (5 min, [ADR 0003](adr/0003-eventos-como-outbox.md)), lembretes e resumos diários.

### Decisões registradas

| ADR | Decisão |
|---|---|
| [0001](adr/0001-arquitetura-em-camadas-pragmatica.md) | Camadas pragmáticas: domínio puro, portas para o que sai do processo, Eloquent na aplicação |
| [0002](adr/0002-autoridade-dos-dados.md) | Autoridade dos dados por campo (fonte < edital < manual), com as regras no domínio |
| [0003](adr/0003-eventos-como-outbox.md) | Eventos de concurso como outbox transacional; alertas pelo menos uma vez, idempotentes |
| [0004](adr/0004-deduplicacao-entre-fontes.md) | Deduplicação: URL → fingerprint → política com vetos e pontuação; fusão manual |
| [0005](adr/0005-leitura-de-editais-regras-e-ia.md) | Editais: regras primeiro, IA em lote só para lacunas, conciliação com revisão humana |

```
app/
├── Domain/            regras puras (só PHP, intl e Carbon) — sem Laravel
│   ├── Enums/         máquina de estados do concurso, escolaridade, formação, canais...
│   ├── Filtering/     FilterCriteria, CargoFilter (avalia CargoFacts/ConcursoFacts)
│   ├── Concursos/     StatusResolver, Fingerprint, TitleSignals, Changes/ (regras de mudança),
│   │                  Dedup/ (política de duplicatas), Bancas/ (identificação da banca),
│   │                  Authority/ (autoridade dos dados por campo), Cargos/ (fusão de listas de cargos)
│   ├── Normalization/ parsers de salário, datas, escolaridade, órgão, TI, formação
│   └── Support/       Typed (leitura tipada de JSON/snapshots)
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

**Quando a `Application` pode usar Eloquent** (critério do ADR 0001, completado no ADR 0002):

- **Pode:** carregar e salvar modelos, leituras simples (`find`, filtros por chave) e mover registros.
- **Vai para uma porta na infraestrutura:** consulta com SQL específico do Postgres (jsonb, `filter`, FTS,
  `case` de prioridade) ou reutilizada em mais de um caso de uso.
- **Vai para o domínio:** toda decisão de negócio que pode ser expressa sobre valores (o que sobrescreve o
  quê, o que é duplicado, que mudança gera que alerta). O caso de uso traduz modelos em valores, pede a
  decisão e aplica o resultado. Exemplo: `CargoMerger` monta `CargoRef`s, chama `CargoListMerge::plan()` e
  executa o plano.

**As regras de negócio mais delicadas ficam no domínio, sem banco.** A autoridade dos dados
(fonte < edital < revisão manual) é uma regra só, usada na coleta, na leitura do edital, na revisão
manual e na fusão de duplicados:

- `AuthorityStamps`: objeto de valor imutável com a autoridade de cada campo (`field_authority`).
- `FieldMerge::incorporate()` (informação nova de uma fonte) e `FieldMerge::combine()` (fusão de
  dois registros duplicados).
- `CargoListMerge::plan()`: decide, entre duas listas de cargos, o que fica, o que sai e o que é
  completado; devolve um plano que a Application aplica no Eloquent (`CargoMerger`).
  `CargoListMerge::acceptsNew()`: com a lista lida do edital, quem só noticia não acrescenta cargos.

Essas regras nasceram em código da Application misturado com Eloquent e tiveram bugs em produção
(cargos lidos do edital perdidos numa fusão, cargo genérico apagado dos dois lados). Extraídas para
funções puras, ganharam testes unitários com tabela de casos e **teste de mutação**
(`composer mutation`, Pest `--mutate`), que mede se os testes realmente pegam uma regra alterada.

**Análise estática por camada:** o app inteiro roda o Larastan no nível 6; a `Application`, no 8
(nulos tratados, listas tipadas); o `Domain`, no 10, o máximo (`composer analyse`).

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

