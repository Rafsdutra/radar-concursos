# ADR 0004 — Deduplicação entre fontes / Cross-source deduplication

[Português](#português) · [English](#english)

---

## Português

**Status:** aceita · **Data:** 2026-11-16

### Contexto

O mesmo concurso aparece em vários lugares: duas ou três notícias de agregadores, a página da banca, PDFs e
o diário oficial. Raramente há um identificador comum: o número do edital falta com frequência ("001/2026",
"01/2026", ou nada), o órgão é escrito de formas diferentes ("Prefeitura Municipal de X", "Município de X",
"PMX") e a lista de cargos varia. Errar para um lado duplica o concurso na tela do usuário; errar para o
outro junta dois concursos diferentes, o que é pior, porque mistura datas, cargos e alertas.

### Decisão

A busca do concurso existente segue três passos, do mais forte para o mais fraco
(`ExistingConcursoFinder`):

1. **A mesma URL da mesma fonte** já vinculada.
2. **Fingerprint** (órgão normalizado + UF + ano + nº do edital + tipo), só quando há número de edital.
3. **Candidatos parecidos**, escolhidos por uma política pura no domínio (`DuplicatePolicy`):
   - candidatos: órgão parecido (`pg_trgm` ≥ 0,55), mesma UF, ainda não homologado ou cancelado, visto nos
     últimos 18 meses; ou, com o órgão escrito de outro jeito, a mesma **assinatura**: data da prova e teto
     salarial iguais ("SEAD MA" × "Secretaria de Estado da Administração", no Concurso Unificado do MA);
   - **vetos**, que reprovam antes de pontuar: tipo diferente (concurso × processo seletivo); prefeitura ou
     câmara de outro lugar (o nome do lugar precisa ser igual: "Novo Xingu" e "Novo Cabrais" passam no
     trigrama); outra página da mesma banca (uma banca não publica o mesmo concurso duas vezes); números de
     edital diferentes; fim de inscrição a mais de 60 dias;
   - **pontuação:** similaridade do órgão × 0,6 + sobreposição de cargos (Jaccard) × 0,3 + mesma data de fim
     0,1 + mesmo edital 0,2; junta a partir de 0,6.

O processamento de cada concurso roda numa transação serializada por órgão, para duas fontes não criarem o
mesmo concurso ao mesmo tempo. O nome canônico do órgão (`OrgaoClassifier::canonical`) unifica as formas
comuns ("Município de X", "Prefeitura do Município de X" → "prefeitura de X").

Para o que escapa, há a fusão manual `concursos:merge {fica} {absorve}`: move fontes, documentos, eventos,
sugestões da IA e acompanhamento dos usuários, e junta campos e cargos pelas regras de autoridade
([ADR 0002](0002-autoridade-dos-dados.md)).

### Alternativas consideradas

- **Só fingerprint:** sem número de edital (a maioria das notícias), cada fonte viraria um concurso.
- **Similaridade de texto do título:** os títulos de agregadores são manchetes ("abre concurso com salários
  de até R$ 19 mil") e se parecem entre concursos diferentes.
- **Aprendizado de máquina:** sem base rotulada, e as regras explícitas são auditáveis e testáveis.

### Consequências

- Os vetos foram escritos a partir de erros reais (Novo Xingu × Novo Cabrais, Esteio 01/2026 × 02/2026) e
  cada um tem teste com o caso que o motivou.
- A política prefere duplicar a juntar errado: um duplicado se resolve com `concursos:merge`; uma fusão
  errada exige separar dados, o que já precisou de backup.
- Mudar o nome canônico exige migração dos órgãos já gravados (o índice é único por nome + UF + esfera).

---

## English

**Status:** accepted · **Date:** 2026-11-16

### Context

The same contest appears in several places: two or three aggregator articles, the exam board's page, PDFs and
the official gazette. There is rarely a shared identifier: the notice number is often missing ("001/2026",
"01/2026", or nothing), the body is written in different ways ("Prefeitura Municipal de X", "Município de X",
"PMX") and the list of positions varies. Erring one way duplicates the contest on the user's screen; erring
the other way merges two different contests, which is worse because it mixes dates, positions and alerts.

### Decision

Finding the existing contest follows three steps, from strongest to weakest (`ExistingConcursoFinder`):

1. **The same URL from the same source**, already linked.
2. **Fingerprint** (normalised body + state + year + notice number + type), only when there is a notice number.
3. **Similar candidates**, chosen by a pure domain policy (`DuplicatePolicy`):
   - candidates: similar body (`pg_trgm` ≥ 0.55), same state, not yet finalised or cancelled, seen in the last
     18 months; or, with the body written differently, the same **signature**: same exam date and same salary
     ceiling ("SEAD MA" × "Secretaria de Estado da Administração", in Maranhão's unified contest);
   - **vetoes**, applied before scoring: different type (contest × temporary hiring); a city hall or council
     of another place (the place name must match: "Novo Xingu" and "Novo Cabrais" pass the trigram test);
     another page of the same exam board (a board does not publish the same contest twice); different notice
     numbers; registration end more than 60 days apart;
   - **score:** body similarity × 0.6 + position overlap (Jaccard) × 0.3 + same end date 0.1 + same notice
     0.2; merge from 0.6.

Each contest is processed in a transaction serialised per body, so two sources cannot create the same contest
at the same time. The canonical body name (`OrgaoClassifier::canonical`) unifies common forms.

For what slips through, there is the manual merge `concursos:merge {keep} {absorb}`: it moves sources,
documents, events, AI suggestions and user tracking, and merges fields and positions using the authority rules
([ADR 0002](0002-autoridade-dos-dados.md#english)).

### Alternatives considered

- **Fingerprint only:** without a notice number (most news), each source would become a separate contest.
- **Title text similarity:** aggregator titles are headlines and look alike across different contests.
- **Machine learning:** there is no labelled data, and explicit rules are auditable and testable.

### Consequences

- The vetoes were written from real mistakes (Novo Xingu × Novo Cabrais, Esteio 01/2026 × 02/2026) and each
  has a test with the case that motivated it.
- The policy prefers duplicating to merging wrongly: a duplicate is fixed with `concursos:merge`; a wrong merge
  requires splitting data, which once needed a backup.
- Changing the canonical name requires migrating stored bodies (the index is unique per name + state + sphere).
