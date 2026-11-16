# ADR 0001 — Arquitetura em camadas pragmática / Pragmatic layered architecture

[Português](#português) · [English](#english)

---

## Português

**Status:** aceita · **Data:** 2026-11-16

### Contexto

O projeto foi organizado em camadas inspiradas na Clean Architecture: `Domain` (regras puras), `Application`
(casos de uso e portas), `Infrastructure` (implementações) e a entrega (`Http`, `Console`, `Jobs`). Pela
definição estrita, a camada de aplicação não deveria conhecer o banco de dados: falaria só com repositórios
e entidades próprias.

Na prática, a camada de aplicação usa os modelos Eloquent (`App\Models`) como modelo de persistência: carrega,
altera e salva concursos, cargos e documentos diretamente, e várias leituras simples são consultas Eloquent.

### Decisão

Manter o Eloquent na camada de aplicação, com regras claras sobre onde a fronteira é rígida e onde é relaxada:

1. **O domínio é puro.** `app/Domain` não conhece Laravel, Eloquent nem as outras camadas. Normalização de
   salários e datas, filtro de cargos, máquina de estados do concurso, deduplicação e regras de mudança vivem
   ali e são testados sem banco.
2. **Tudo que sai do processo passa por uma porta** (`app/Application/Contracts`): HTTP de coleta, leitura de
   PDF, IA (Anthropic), filas, push/e-mail, relógio (PSR-20), transações e locks. É aí que a troca de
   implementação e os testes com dublês realmente importam.
3. **Leituras complexas ou específicas do Postgres vão para objetos de consulta** na infraestrutura, atrás de
   uma porta: busca e listagem (`ConcursoSearch` → `ConcursoListingQuery`), fila de revisão
   (`ReviewQueueQuery`), calendário (`CalendarSource`) e fila da IA (`LlmQueue`). O caso de uso fica com a
   regra (o que entra na fila, que datas viram eventos); o SQL fica isolado.
4. **Escritas e leituras simples usam Eloquent diretamente** no caso de uso (`$doc->update(...)`,
   `Concurso::query()->find(...)`).
5. **As regras são verificadas por teste** (`tests/Unit/ArchitectureTest.php`): domínio puro, aplicação sem
   facades/helpers globais nem infraestrutura, controllers finos, portas como interfaces.

### Alternativas consideradas

- **Pureza total** (repositórios + entidades próprias + mapeamento de/para Eloquent): mais de 70 arquivos
  afetados, muito código de mapeamento, perda de recursos do Eloquent (relações, eager loading, scopes) e risco
  de regressão. Em um projeto Laravel, o ganho não paga o custo.
- **Sem camadas** (lógica em controllers e models, o "Laravel padrão"): mais simples no início, mas as regras de
  coleta, deduplicação e autoridade dos dados ficariam espalhadas e difíceis de testar.

### Consequências

- Os casos de uso dependem do esquema do banco por meio dos modelos; mudar o ORM exigiria mexer neles.
  Aceitável: trocar o Eloquent não é um objetivo.
- Testes de caso de uso rodam com banco (Postgres de teste, transação por teste). As regras de domínio e os
  parsers são testados sem banco.
- Critério para extrair uma nova porta de leitura: consulta com SQL específico do Postgres (jsonb, `filter`,
  `case`, FTS), reutilizada em mais de um caso de uso, ou que esconde uma regra de ordenação/prioridade.
  Próximos candidatos: favoritos do dashboard (`GetDashboard`) e a fila de documentos
  (`ProcessPendingDocuments`).

---

## English

**Status:** accepted · **Date:** 2026-11-16

### Context

The project is organised in layers inspired by Clean Architecture: `Domain` (pure rules), `Application` (use
cases and ports), `Infrastructure` (implementations) and delivery (`Http`, `Console`, `Jobs`). By the strict
definition, the application layer should not know about the database and would only talk to repositories and
its own entities.

In practice, the application layer uses the Eloquent models (`App\Models`) as its persistence model: it loads,
changes and saves contests, positions and documents directly, and several simple reads are Eloquent queries.

### Decision

Keep Eloquent in the application layer, with clear rules about where the boundary is strict and where it is
relaxed:

1. **The domain is pure.** `app/Domain` knows nothing about Laravel, Eloquent or the other layers. Salary and
   date normalisation, position filtering, the contest state machine, deduplication and change rules live
   there and are tested without a database.
2. **Everything that leaves the process goes through a port** (`app/Application/Contracts`): scraping HTTP, PDF
   reading, AI (Anthropic), queues, push/e-mail, clock (PSR-20), transactions and locks. That is where swapping
   implementations and testing with doubles really matters.
3. **Complex or Postgres-specific reads move to query objects** in the infrastructure, behind a port: search and
   listing (`ConcursoSearch` → `ConcursoListingQuery`), review queue (`ReviewQueueQuery`), calendar
   (`CalendarSource`) and the AI queue (`LlmQueue`). The use case keeps the rule (what gets queued, which dates
   become events); the SQL is isolated.
4. **Writes and simple reads use Eloquent directly** in the use case (`$doc->update(...)`,
   `Concurso::query()->find(...)`).
5. **The rules are enforced by a test** (`tests/Unit/ArchitectureTest.php`): pure domain, no facades/global
   helpers or infrastructure in the application layer, thin controllers, ports as interfaces.

### Alternatives considered

- **Full purity** (repositories + own entities + mapping to/from Eloquent): more than 70 files affected, a lot of
  mapping code, losing Eloquent features (relations, eager loading, scopes) and regression risk. In a Laravel
  project the benefit does not pay for the cost.
- **No layers** (logic in controllers and models, "default Laravel"): simpler at first, but the scraping,
  deduplication and data-authority rules would be scattered and hard to test.

### Consequences

- Use cases depend on the database schema through the models; replacing the ORM would require changing them.
  Acceptable: replacing Eloquent is not a goal.
- Use-case tests run against a database (test Postgres, one transaction per test). Domain rules and parsers are
  tested without a database.
- Criteria for extracting a new read port: a query with Postgres-specific SQL (jsonb, `filter`, `case`, FTS),
  reused by more than one use case, or hiding an ordering/priority rule. Next candidates: dashboard favourites
  (`GetDashboard`) and the document queue (`ProcessPendingDocuments`).
