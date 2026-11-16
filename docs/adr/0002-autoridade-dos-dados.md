# ADR 0002 — Autoridade dos dados / Data authority

[Português](#português) · [English](#english)

---

## Português

**Status:** aceita · **Data:** 2026-11-16

### Contexto

O mesmo concurso chega por vários caminhos: notícias de agregadores (PCI, Concursos no Brasil), a página da
banca, o edital em PDF (lido por regras ou pela IA) e a revisão manual no painel. As fontes discordam: o
agregador arredonda o salário, publica o prazo antigo depois de uma prorrogação ou escreve o nome do cargo de
outro jeito. A reverificação diária reprocessa todos os concursos ativos, então "o último que escreve vence"
faria uma notícia velha desfazer, todo dia, o que foi lido no edital ou corrigido à mão.

### Decisão

1. **Três níveis de autoridade:** fonte (quem noticia) < edital (lido do PDF, por regras ou IA) < revisão
   manual. Um valor só é sobrescrito por autoridade igual ou maior; valor nulo nunca apaga o que já se sabe.
2. **A autoridade é guardada por campo** (`field_authority`, jsonb, em `concursos` e `cargos`). Campo sem
   registro vale "fonte"; só se grava o que veio de autoridade maior.
3. **A lista de cargos também tem autoridade.** Se algum cargo foi lido do edital ou revisado, quem só
   noticia completa os cargos que já existem, mas não acrescenta outros (seriam o mesmo cargo escrito de outro
   jeito, como "Professor Ciências" e "Professor de Ciências").
4. **As regras são funções puras no domínio** (`app/Domain/Concursos/Authority` e `.../Cargos`):
   `AuthorityStamps` (objeto de valor imutável), `FieldMerge::incorporate()` (informação nova de uma fonte),
   `FieldMerge::combine()` (fusão de duplicados) e `CargoListMerge` (fusão de listas e lista fechada). A
   camada de aplicação lê os modelos, pede a decisão ao domínio e aplica o resultado no Eloquent.

### Por que as regras saíram da camada de aplicação

A primeira versão vivia em casos de uso, misturada com Eloquent, e teve três bugs em produção no mesmo dia:
a fusão de duplicados apagava o cargo lido do edital quando o nome era igual nos dois lados; o cargo genérico
era apagado dos dois lados quando nenhum tinha cargos de verdade; e a regra da lista fechada bloqueava também
a IA. Os três exigiam banco para reproduzir. Como funções sobre valores, viraram tabelas de casos que rodam em
milissegundos e entram no teste de mutação. Isso completa o critério do [ADR 0001](0001-arquitetura-em-camadas-pragmatica.md):
**o caso de uso pode usar Eloquent para carregar e salvar, mas a decisão de negócio que pode ser expressa sobre
valores fica no domínio.**

### Consequências

- Uma correção manual nunca é desfeita pela coleta, e o edital não é desfeito por notícia.
- Um valor errado vindo do edital só sai pela revisão manual ou por outro edital (retificação).
- Uma lista de cargos lida do edital de forma incompleta não é completada por agregadores; a fila de revisão
  mostra o que falta.

---

## English

**Status:** accepted · **Date:** 2026-11-16

### Context

The same contest arrives through several paths: aggregator news (PCI, Concursos no Brasil), the exam board's
page, the PDF notice (read by rules or by the AI) and manual review in the admin panel. Sources disagree: the
aggregator rounds the salary, publishes the old deadline after an extension, or spells the position name
differently. The daily recheck reprocesses every active contest, so "last writer wins" would let stale news
undo, every day, what was read from the notice or fixed by hand.

### Decision

1. **Three authority levels:** source (news) < notice (read from the PDF, by rules or AI) < manual review. A
   value is only overwritten by equal or higher authority; a null value never erases what is already known.
2. **Authority is stored per field** (`field_authority`, jsonb, on `concursos` and `cargos`). A field with no
   stamp counts as "source"; only higher authority is recorded.
3. **The list of positions has authority too.** If any position was read from the notice or reviewed, a
   news source can complete existing positions but not add new ones (they would be the same position spelled
   differently).
4. **The rules are pure functions in the domain** (`app/Domain/Concursos/Authority` and `.../Cargos`):
   `AuthorityStamps` (immutable value object), `FieldMerge::incorporate()` (new information from a source),
   `FieldMerge::combine()` (merging duplicates) and `CargoListMerge` (list merge and closed list). The
   application layer loads the models, asks the domain for the decision and applies it with Eloquent.

### Why the rules left the application layer

The first version lived in use cases, mixed with Eloquent, and had three production bugs on the same day:
merging duplicates deleted the position read from the notice when both sides had the same name; the generic
position was deleted from both sides when neither had real positions; and the closed-list rule also blocked
the AI. All three needed a database to reproduce. As functions over values, they became case tables that run
in milliseconds and are covered by mutation testing. This completes the criterion of
[ADR 0001](0001-arquitetura-em-camadas-pragmatica.md#english): **a use case may use Eloquent to load and save,
but a business decision that can be expressed over values belongs in the domain.**

### Consequences

- A manual correction is never undone by scraping, and the notice is never undone by news.
- A wrong value from the notice only goes away through manual review or another notice (a correction).
- A list of positions read incompletely from the notice is not completed by aggregators; the review queue
  shows what is missing.
