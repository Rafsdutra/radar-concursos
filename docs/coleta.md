# Coleta, editais e IA

[← README](../README.md)

## Coleta

| Fonte | Tipo | Observações |
|---|---|---|
| PCI Concursos | agregador | listagem regional + texto da notícia; links de edital ficam atrás de captcha e não são coletados |
| Concursos no Brasil | agregador | inclui previstos e federais com vagas na UF |
| Gran Cursos (blog) | agregador | feed RSS filtrado pela categoria de estado e pela etiqueta de situação; cargos, vagas e salários das tabelas da matéria (as do concurso anterior ficam de fora) |
| Querido Diário | diário oficial | API v1 (`api.queridodiario.org.br`); cobertura parcial registrada por coleta; registros com baixa confiança |
| Diário Oficial da União | diário oficial | INLabs, o canal oficial de dados abertos do DOU (o site `in.gov.br` proíbe robôs): zips de XML das Seções 1 e 3 (e extras), um por dia, baixados uma vez com conta gratuita (`INLABS_EMAIL`/`INLABS_PASSWORD`). Entram editais de abertura e portarias de autorização de órgãos de PR/SC/RS/MA ou nacionais (`FederalUfLocator`); nasce desativada até a conta ser configurada |
| Diário Oficial do RS | diário oficial | API pública do site (`doe-backend.pro.rs.gov.br`): busca por termo e período, texto completo e órgão de cada matéria |
| Diário Oficial do MA | diário oficial | busca do site (trechos com edição e página) + PDF da edição, baixado uma vez por coleta; só as páginas com trecho são lidas |
| Diário Oficial do PR (DIOE) | diário oficial | busca da plataforma nova (Elasticsearch) + PDF da página (o texto da busca mistura as colunas) |
| Diário Oficial de SC | diário oficial | sem busca pública: lista de edições + PDF de cada edição (~6 MB), baixado uma vez e lido página a página |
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
- **Duplicados que escaparam:** Admin → Duplicados lista pares em andamento do mesmo órgão com o mesmo
  edital, a mesma data de prova, o mesmo fim de inscrições ou metade dos cargos em comum (editais
  diferentes nunca são par; `DuplicateSignals`). "Juntar" usa o `MergeConcursos` com o tipo escolhido
  (a duplicata típica é a mesma notícia lida como concurso numa fonte e como seletivo em outra);
  "Não são o mesmo" grava o par em `concurso_duplicate_dismissals` e ele não volta. Na linha de comando:
  `concursos:merge {fica} {absorve}`.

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
  regras deixou lacunas entram na fila da IA (`documents.llm_status`). O `llm:submit` (a cada 5 horas) envia a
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
- **Nomes que não são cargo** (duas camadas):
  1. **Regras** (`NotACargo`, sem custo): taxa, título de seção, frase da notícia, etapa ("Avaliação psicológica",
     "Prova de…", "Exame médico…") e fórmula de nota ("PT = …") nunca entram; disciplina da prova ("Língua
     Portuguesa", "Conhecimentos Específicos", "Noções de…") só fica de fora sem vaga nem salário ("Matemática"
     com vagas é área de Professor). `cargos:prune-invalid [--apply]` aplica as regras ao que já está gravado.
  2. **IA** (`cargos:review-names`, de hora em hora, com a IA ligada): o que as regras não confirmam
     (`UnconfirmedCargo`: sem vaga nem salário e sem nome de ocupação) vai, com a lista inteira, numa chamada
     curta (`LLM_CARGO_MODEL`, padrão o mesmo de `LLM_MODEL`; até `LLM_CARGO_DAILY_LIMIT` concursos por dia). Ela
     só remove esses nomes em dúvida; revisão manual nunca sai. Os recusados ficam em `concursos.cargos_rejeitados`
     (a coleta não os traz de volta) e a lista só volta para a IA quando muda (`cargos_verificados_hash`).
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

