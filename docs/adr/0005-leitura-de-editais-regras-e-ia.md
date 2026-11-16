# ADR 0005 — Leitura de editais: regras primeiro, IA em lote / Reading notices: rules first, batch AI

[Português](#português) · [English](#english)

---

## Português

**Status:** aceita · **Data:** 2026-11-16

### Contexto

O que interessa ao usuário (salário, escolaridade, vagas e jornada de cada cargo, datas e taxas) quase sempre
está só no edital em PDF, numa tabela no meio de dezenas de páginas. Os editais variam muito entre bancas;
alguns são escaneados. Ler tudo com um LLM resolveria a variedade, mas custaria caro, seria lento e tornaria
cada número dependente de um modelo probabilístico, sem forma simples de auditar.

### Decisão

1. **Regras primeiro.** O texto sai do `pdftotext -layout`; parsers específicos leem os dois modelos de quadro
   de cargos mais comuns, o cronograma, as taxas e o número do edital. São testados com editais reais salvos em
   `tests/Fixtures`.
2. **IA só para as lacunas.** Um edital vai para a IA quando as regras não leram os cargos, ou deixaram salário,
   escolaridade ou o período de inscrição sem identificar. O PDF original só é enviado quando não há texto (escaneado) ou o quadro
   não foi lido; senão vai o texto.
3. **Em lote e com saída restrita.** Message Batches API da Anthropic (metade do preço), saída JSON validada
   por schema, limite diário, fila priorizada (inscrições abertas e prazo mais curto primeiro) e um
   interruptor no painel do admin.
4. **Conciliação, não substituição** (`ReconcileExtraction`). As duas leituras são comparadas campo a campo:
   - lacuna das regras é preenchida pela IA;
   - concordância é registrada;
   - **divergência vai para revisão humana**, com as duas versões lado a lado;
   - cargos casam por nome exato e depois por nome contido único; a IA pode corrigir um nome truncado ou com
     marca de nota de rodapé;
   - quando as regras claramente falharam (a IA traz pelo menos 4 vezes mais cargos), a lista da IA substitui
     a das regras;
   - cargo revisado à mão nunca é renomeado nem removido ([ADR 0002](0002-autoridade-dos-dados.md)).
5. **Reaproveitamento sem custo.** As sugestões ficam guardadas; mudar a conciliação e rodar `llm:reapply`
   reaplica tudo sem nova chamada à API.

### Consequências

- Num teste real, 8 editais custaram cerca de US$ 1,36; metade foi aplicada sozinha e metade foi para revisão
  com as divergências destacadas.
- O número que o usuário vê tem origem rastreável: regra, IA ou revisão.
- A precisão é medida pelo `llm:eval` contra um gabarito conferido à mão ([avaliação](../avaliacao.md)): em
  10 editais (306 cargos), regras 80% e IA 100% dos cargos encontrados. A medida mostrou que a conciliação
  não acrescentava cargos que só a IA encontrou (96%). Desde então, esses cargos entram quando o nome
  aparece no texto do edital, e os pedaços de linha que as regras leram como cargo saem (100% nesses
  editais; sem evidência no texto, o cargo continua indo para a revisão).

---

## English

**Status:** accepted · **Date:** 2026-11-16

### Context

What users care about (salary, education, openings and hours of each position, dates and fees) is almost
always only in the PDF notice, in a table somewhere in dozens of pages. Notices vary a lot between exam boards;
some are scanned. Reading everything with an LLM would handle the variety, but it would be expensive, slow, and
would make every number depend on a probabilistic model with no simple way to audit it.

### Decision

1. **Rules first.** Text comes from `pdftotext -layout`; dedicated parsers read the two most common position
   table layouts, the schedule, fees and the notice number. They are tested against real notices saved in
   `tests/Fixtures`.
2. **AI only for the gaps.** A notice goes to the AI when the rules did not read the positions, or left salary,
   education or the registration period unidentified. The original PDF is sent only when there is no text (scanned) or the table was
   not read; otherwise the text is sent.
3. **Batched, with constrained output.** Anthropic's Message Batches API (half price), JSON output validated by
   a schema, a daily limit, a prioritised queue (open registration and nearest deadline first) and a switch in
   the admin panel.
4. **Reconciliation, not replacement** (`ReconcileExtraction`). Both readings are compared field by field:
   - a gap in the rules is filled by the AI;
   - agreement is recorded;
   - **disagreement goes to human review**, with both versions side by side;
   - positions match by exact name, then by a unique contained name; the AI can fix a truncated name or one
     with a footnote mark;
   - when the rules clearly failed (the AI finds at least 4 times as many positions), the AI's list replaces
     the rules' list;
   - a manually reviewed position is never renamed or removed ([ADR 0002](0002-autoridade-dos-dados.md#english)).
5. **Free reuse.** Suggestions are stored; changing the reconciliation and running `llm:reapply` reapplies
   everything without calling the API again.

### Consequences

- In a real run, 8 notices cost about US$ 1.36; half were applied automatically and half went to review with
  the disagreements highlighted.
- Every number the user sees has a traceable origin: rules, AI or review.
- Accuracy is measured by `llm:eval` against a hand-checked answer key ([evaluation](../avaliacao.md), in
  Portuguese): on 10 notices (306 positions), rules found 80% and the AI 100% of the positions. The
  measurement showed that reconciliation did not add positions only the AI found (96%). Since then, those
  positions are added when their name appears in the notice text, and line fragments the rules read as
  positions are removed (100% on these notices; without evidence in the text, they still go to review).
