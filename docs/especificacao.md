# Projeto: Radar de Concursos (Sul + Maranhão)

## Papel
Você é um engenheiro de software sênior. Vai implementar, do zero e em fases, um sistema web
que coleta concursos públicos, filtra os que interessam e avisa sobre novidades por
notificação no sistema, push no celular e e-mail. Escreva código de produção: tipado,
testado e com logs. Antes de cada fase, mostre um plano curto. Ao fim de cada fase, liste o
que foi entregue e como testar.

## Objetivo
1. **Busca inicial (backfill):** varrer as fontes e cadastrar os concursos abertos ou previstos
   que se encaixem nos critérios.
2. **Monitoramento contínuo:** detectar concursos novos e mudanças nos que já existem
   (edital publicado, inscrições abertas, prazo prorrogado, retificação) e alertar.
3. **Dashboard:** listar, filtrar, favoritar, acompanhar e gerenciar os concursos e as fontes.

## Critérios de interesse (configuráveis pelo dashboard, não fixos no código)
- **Região:** PR, SC, RS e MA. Valem órgãos estaduais e municipais desses estados e órgãos
  federais com vagas lotadas neles.
- **Escolaridade:** nível médio e superior (de qualquer área, não só TI).
- **Remuneração:** mínimo de R$ 4.000,00 por cargo.
  - Considerar remuneração inicial = vencimento básico + gratificações fixas descritas no edital.
    Guardar os dois valores separados (`salario_base` e `remuneracao_total`) e deixar o usuário
    escolher qual campo o filtro usa.
  - Faixas ("de R$ 3.800 a R$ 6.200") → guardar mínimo e máximo; o filtro usa o máximo por
    padrão (configurável).
  - Salário não informado → não descartar; marcar como `salario_desconhecido` e mostrar
    numa aba separada.
- **Destaque de TI:** cargos de TI (analista de sistemas, desenvolvedor, suporte, segurança da
  informação, banco de dados, redes etc.) entram com uma tag e prioridade maior, mas os
  outros cargos também entram.
- O filtro é aplicado **por cargo**, não por concurso. Um concurso entra se pelo menos um
  cargo dele passar; o dashboard mostra quais cargos passaram.

## Stack
- **Backend:** PHP 8.3+, Laravel (versão estável mais recente).
- **Frontend:** Vue 3 + TypeScript, via Inertia.js (monólito, sem API separada), Vite,
  Tailwind CSS e uma biblioteca de componentes (PrimeVue ou shadcn-vue).
- **Banco:** PostgreSQL. Usar full-text search em português com `unaccent` para buscar por
  órgão, cargo e cidade.
- **Filas e cache:** Redis + Laravel Horizon.
- **Agendamento:** Laravel Scheduler (`schedule:run` via cron ou `schedule:work` no container).
- **Tempo real no sistema:** Laravel Reverb (WebSockets) + Laravel Echo no Vue.
- **Push no celular:** o app é uma PWA (manifest + service worker) com Web Push usando VAPID,
  via `laravel-notification-channels/webpush`. Funciona no Android e no iOS 16.4+ com a PWA
  adicionada à tela inicial. Deixar a camada de notificação preparada para um canal FCM
  no futuro.
- **E-mail:** Laravel Mail com fila (SMTP configurável; Resend, Mailgun ou SES em produção).
- **Scraping:** Guzzle + `symfony/dom-crawler` para HTML estático. Para páginas que dependem
  de JavaScript, usar `spatie/browsershot` (Puppeteer) só nas fontes que precisarem.
- **PDF de edital:** `pdftotext` (poppler-utils) com `smalot/pdfparser` como fallback.
- **Extração estruturada (opcional, atrás de feature flag):** um LLM via API para extrair
  cargos, escolaridade, vagas, salários e datas do texto do edital, devolvendo JSON validado
  por um schema. Sempre guardar o texto bruto, para poder reprocessar.
- **Infra:** Docker Compose (app, worker do Horizon, scheduler, Reverb, Postgres, Redis,
  Mailpit em desenvolvimento). Deve rodar numa VPS pequena.
- **Qualidade:** Pest, Larastan (nível 6+), Laravel Pint, ESLint + Prettier, CI no GitHub Actions.

## Fontes de dados (padrão Adapter/Strategy)
Crie a interface `SourceAdapter` com `fetchListing(): iterable<RawItem>`,
`fetchDetail(RawItem): RawConcurso` e `health(): SourceHealth`. Cada fonte é uma classe; as
fontes ficam numa tabela `sources` (ativa/inativa, frequência, último sucesso, erro mais recente).

Fontes iniciais, em ordem de prioridade (antes de implementar cada uma, verifique a estrutura
atual do site, o robots.txt e os termos de uso):
1. **Agregadores de notícias de concursos** (páginas por estado: PR, SC, RS, MA). São a melhor
   fonte de "novos e previstos". Implemente um adapter por site.
2. **Bancas organizadoras com atuação forte nesses estados.** Exemplos: Sul — Fundatec,
   Objetiva, Legalle, La Salle (RS); FEPESE, IESES (SC); Instituto AOCP, NC-UFPR, IBFC (PR).
   Nacionais — FGV, Cebraspe, FCC, Vunesp, Consulplan, IDECAN, IBADE. MA — Fundação
   Sousândrade e as bancas que mais aparecem em prefeituras do estado. Mantenha essa lista
   como seed editável, não fixa no código.
3. **Diários oficiais:** API pública do Querido Diário (Open Knowledge Brasil) para diários
   municipais, buscando termos como "concurso público", "edital de abertura" e "processo
   seletivo". A cobertura é parcial; registre quais municípios ela cobre. Diários oficiais
   estaduais (DOE-PR, DOE-SC, DOE-RS, DOE-MA) entram como adapters em fase posterior.
4. **Entrada manual:** formulário no dashboard para cadastrar um concurso pela URL do edital.
   O sistema baixa e extrai os dados do mesmo jeito.

Regras de coleta:
- User-Agent identificável, rate limit por domínio (ex.: 1 requisição a cada 3–5 s), retries
  com backoff, timeout e cache HTTP (ETag/Last-Modified quando houver).
- Respeitar o robots.txt; se uma fonte proibir a coleta, desative o adapter e registre o motivo.
- Guardar o HTML/PDF bruto (ou um hash + caminho no storage) para auditoria e reprocessamento.
- Um adapter que falhar não pode derrubar os outros. Cada fonte roda num job próprio.
- Health check: se uma fonte ficar 24 h sem sucesso ou retornar 0 itens de forma anômala,
  notificar o administrador (o layout do site provavelmente mudou).

## Pipeline
`Coleta → Normalização → Extração de cargos → Deduplicação → Classificação/Filtro → Detecção de mudanças → Notificação`

- **Normalização:** UF, município (usar a tabela de municípios do IBGE como seed), órgão,
  banca, esfera (municipal/estadual/federal), poder, datas em `date`, valores em centavos (int).
- **Escolaridade:** mapear variações ("ensino médio completo", "nível médio/técnico",
  "graduação em qualquer área", "nível superior") para um enum
  `fundamental | medio | tecnico | superior`. Técnico conta como médio no filtro.
- **Deduplicação:** o mesmo concurso aparece em várias fontes. Gerar uma fingerprint a partir
  de órgão normalizado + UF + ano + número do edital (quando houver) e usar similaridade de
  texto (`pg_trgm`) como desempate. Guardar todas as fontes de um concurso em
  `concurso_sources`.
- **Status do concurso (máquina de estados):** `previsto → autorizado → banca_definida →
  edital_publicado → inscricoes_abertas → inscricoes_encerradas → provas_realizadas →
  homologado | suspenso | cancelado`.
- **Detecção de mudanças:** guardar snapshots/versões. Uma mudança relevante (status, datas
  de inscrição, salário, nº de vagas, nova retificação) gera um `ConcursoEvent`.

## Modelo de dados (mínimo)
- `sources`, `source_runs` (logs de execução: itens lidos, novos, erros, duração)
- `orgaos`, `bancas`, `municipios`
- `concursos` (órgão, UF, município, esfera, banca, status, links do edital, datas de
  inscrição/prova, taxa, fingerprint, `first_seen_at`, `last_checked_at`)
- `cargos` (concurso_id, nome, área, `is_ti`, escolaridade, vagas, cadastro_reserva,
  salario_base, remuneracao_total, salario_min, salario_max, jornada, `matches_filter`)
- `concurso_sources`, `concurso_versions`, `concurso_events`
- `documents` (editais/retificações em PDF: url, hash, texto extraído)
- `users`, `filter_profiles` (perfis de filtro salvos; o usuário pode ter mais de um),
  `user_concurso` (favorito, status pessoal: interessado / inscrito / descartado, anotações)
- `push_subscriptions`, `notification_preferences` (canal × tipo de evento × frequência)
- `notifications` (tabela padrão do Laravel)

## Notificações
Tipos de evento:
- Novo concurso compatível com algum perfil de filtro (com prioridade maior quando tiver
  cargo de TI)
- Concurso previsto que publicou edital
- Inscrições abertas
- Prazo de inscrição terminando (lembretes a 7, 3 e 1 dia, configuráveis)
- Retificação ou alteração relevante num concurso favoritado
- Data de prova se aproximando (para concursos marcados como "inscrito")
- Falha em fonte (apenas admin)

Canais: `database` (sininho no app, em tempo real via Reverb), `webpush` e `mail`. O usuário
escolhe, por tipo de evento, quais canais recebem e se o e-mail sai na hora ou num resumo
diário (digest às 7h, America/Sao_Paulo). Nunca notificar o mesmo evento duas vezes no mesmo
canal (chave de idempotência). Respeitar um horário de silêncio para o push (configurável).

## Dashboard (Vue)
- **Início:** cards com novos nas últimas 24 h e 7 dias, inscrições abertas, prazos da
  semana, favoritos; mini-gráfico de concursos encontrados por UF.
- **Listagem:** tabela/cards com filtros por UF, município, esfera, escolaridade, faixa
  salarial, status, área/TI, banca, prazo de inscrição e busca textual; ordenação por salário,
  prazo de inscrição e data de descoberta; paginação no servidor; filtros refletidos na URL.
- **Detalhe do concurso:** cargos (destacando os que passaram no filtro), datas, links do
  edital e das retificações, linha do tempo de eventos, fontes, anotações pessoais, botões
  de favoritar e mudar o status pessoal.
- **Calendário:** inscrições e provas.
- **Perfis de filtro:** CRUD, com uma prévia de quantos concursos atuais casam com o filtro.
- **Notificações:** central com lidas/não lidas e preferências por canal; botão para ativar
  o push (pede permissão e registra a subscription) e botão de "enviar teste".
- **Admin → Fontes:** status, última execução, erros, botão "rodar agora", ativar/desativar;
  logs das execuções.
- **Admin → Revisão:** fila de itens com extração de baixa confiança (salário ou escolaridade
  não identificados) para corrigir manualmente.
- Responsivo e mobile-first (vai ser muito usado pelo celular como PWA), com tema escuro.

## Agendamento
- Agregadores: a cada 2–3 h. Bancas: a cada 6 h. Diários oficiais: 1x ao dia (manhã).
- Reverificar concursos ativos (não encerrados): 1x ao dia.
- Lembretes de prazo e digest de e-mail: diário.
- Limpeza de snapshots antigos e de subscriptions de push inválidas (HTTP 410): semanal.
- Comando `php artisan concursos:backfill {--source=} {--uf=}` para a busca inicial,
  idempotente e que pode ser retomado.

## Segurança e operação
- Autenticação com Laravel Breeze/Fortify (Inertia + Vue), 2FA opcional; papéis admin/usuário.
- Segredos só em `.env` (chaves VAPID, SMTP, chave do LLM). Nada sensível em log.
- Rate limit nas rotas públicas; política de CORS restrita.
- Logs estruturados por fonte/job; monitoramento das filas no Horizon; erros reportados para
  Sentry (opcional).
- Backup diário do Postgres.

## Testes
- Testes unitários dos normalizadores: salário ("R$ 4.512,33", "4.512,33 + gratificação",
  faixas, "a definir"), escolaridade, datas em português ("15 de dezembro de 2026").
- Cada adapter testado com **fixtures HTML/PDF salvas** (sem rede nos testes).
- Testes de feature: dedup, detecção de mudança gerando evento, notificação enviada uma única
  vez por canal, filtro por cargo.
- Teste E2E básico do dashboard (Playwright ou Cypress), opcional.

## Fases de entrega
1. **Fundação:** Docker, Laravel + Inertia + Vue + TS, autenticação, schema, seeds (UFs,
   municípios, bancas), CI.
2. **Coleta MVP:** interface de adapter, 2 agregadores + Querido Diário, normalização,
   dedup, backfill, logs de execução.
3. **Dashboard MVP:** listagem com filtros, detalhe, favoritos, perfis de filtro.
4. **Alertas:** eventos, notificações database + e-mail + Web Push (PWA), preferências,
   lembretes de prazo, Reverb.
5. **Mais fontes e robustez:** adapters de bancas, extração de PDF, extração via LLM com fila
   de revisão, health check de fontes, calendário.
6. **Polimento:** testes E2E, performance (índices, cache de contagens), documentação
   (README com setup, como criar um adapter novo, como gerar as chaves VAPID e como fazer
   deploy).

## Critérios de aceite
- `docker compose up` + `php artisan migrate --seed` + `php artisan concursos:backfill` deixam
  o sistema funcionando com dados reais.
- Um concurso novo que case com o filtro gera notificação no sininho, push no celular e
  e-mail em até ~3 h depois de aparecer numa fonte ativa.
- Nenhum concurso duplicado na listagem quando ele vem de várias fontes.
- Cargos abaixo de R$ 4.000, ou de nível fundamental, não aparecem na listagem padrão.
  Os de salário desconhecido aparecem numa aba à parte.
- Uma fonte quebrada é sinalizada no painel e não interrompe as outras.

Comece pela Fase 1. Antes de escrever código, me mostre a árvore de diretórios proposta e o
diagrama do schema (Mermaid).
