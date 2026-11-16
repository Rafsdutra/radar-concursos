# ADR 0003 — Eventos de concurso como outbox transacional / Contest events as a transactional outbox

[Português](#português) · [English](#english)

---

## Português

**Status:** aceita · **Data:** 2026-11-16

### Contexto

Mudanças num concurso (descoberto, edital publicado, inscrições abertas, prorrogação, retificação, salário
alterado) precisam virar alertas no sininho, por push e por e-mail. A detecção acontece dentro da transação que
grava o concurso. Enviar o alerta ali mesmo teria dois problemas: se a transação fosse desfeita depois, o
usuário receberia um alerta de algo que não existe; e uma falha no envio (push fora do ar) derrubaria a coleta.

### Decisão

1. **O evento é gravado na mesma transação da mudança**, na tabela `concurso_events`, com
   `dispatched_at = null`. É um *transactional outbox*: o evento existe se, e somente se, a mudança existe.
2. **Um despachante separado** (`DispatchConcursoEvents`, a cada 5 minutos, protegido por um mutex) lê os
   eventos pendentes em ordem, agrupa por concurso, decide o público (perfil compatível ou favorito) e cria as
   entregas. Só então marca `dispatched_at`.
3. **Entrega pelo menos uma vez, com consumidor idempotente.** Se o processo cair entre criar as entregas e
   marcar o evento, o lote é reprocessado; a chave `sha256(usuário|tipo|referência|canal)`, única em
   `notification_deliveries`, impede o alerta duplicado.
4. **Um alerta por concurso e usuário em cada lote:** vence o tipo mais específico
   (`NotificationType::precedence()`). Um concurso novo que já chega com inscrições abertas gera só "novo
   concurso".
5. **Eventos velhos não alertam** (mais de 48 h, por exemplo de um reprocessamento): são marcados sem envio.

### Alternativas consideradas

- **Eventos do Laravel com listeners em fila:** o despacho acontece no `dispatch()`, que não sabe se a
  transação vai ser confirmada (`afterCommit` resolve só parte disso) e não deixa um registro consultável do
  que foi notificado.
- **Broker externo (Kafka, RabbitMQ):** infraestrutura a mais para um volume de dezenas de eventos por hora,
  numa VM de 12 GB.

### Consequências

- A tabela de eventos é também a linha do tempo exibida no detalhe do concurso.
- O atraso até o alerta é de até 5 minutos, aceitável para concursos.
- Uma fusão de duplicados move os eventos sem criar novos, então não gera alertas.

---

## English

**Status:** accepted · **Date:** 2026-11-16

### Context

Changes to a contest (discovered, notice published, registration open, extension, correction, salary changed)
must become alerts in the in-app bell, via push and by e-mail. Detection happens inside the transaction that
saves the contest. Sending the alert right there has two problems: if the transaction were later rolled back,
the user would be alerted about something that does not exist; and a delivery failure (push service down)
would break scraping.

### Decision

1. **The event is written in the same transaction as the change**, in the `concurso_events` table, with
   `dispatched_at = null`. This is a *transactional outbox*: the event exists if and only if the change exists.
2. **A separate dispatcher** (`DispatchConcursoEvents`, every 5 minutes, guarded by a mutex) reads pending
   events in order, groups them by contest, decides the audience (matching profile or favourite) and creates
   the deliveries. Only then does it set `dispatched_at`.
3. **At-least-once delivery with an idempotent consumer.** If the process dies between creating deliveries and
   marking the event, the batch is processed again; the `sha256(user|type|reference|channel)` key, unique in
   `notification_deliveries`, prevents a duplicate alert.
4. **One alert per contest and user in each batch:** the most specific type wins
   (`NotificationType::precedence()`). A new contest that arrives with registration already open only produces
   "new contest".
5. **Old events do not alert** (older than 48 h, e.g. from reprocessing): they are marked without sending.

### Alternatives considered

- **Laravel events with queued listeners:** dispatch happens at `dispatch()`, which does not know whether the
  transaction will commit (`afterCommit` only solves part of it) and leaves no queryable record of what was
  notified.
- **An external broker (Kafka, RabbitMQ):** extra infrastructure for tens of events per hour on a 12 GB VM.

### Consequences

- The events table is also the timeline shown on the contest page.
- Alerts are delayed by up to 5 minutes, which is acceptable for public exams.
- Merging duplicates moves events without creating new ones, so it triggers no alerts.
