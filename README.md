# EditalRadar (Radar de Concursos)

[![CI](https://github.com/Rafsdutra/radar-concursos/actions/workflows/ci.yml/badge.svg)](https://github.com/Rafsdutra/radar-concursos/actions/workflows/ci.yml)

**Português** · [English](README.en.md)

Monitora concursos públicos no Sul do Brasil e no Maranhão, lê os editais em PDF, filtra **por cargo** o que
interessa a cada pessoa e avisa sobre novidades no app, por push (PWA) e por e-mail.

![Listagem de concursos compatíveis](docs/img/concursos.png)

## O problema

As informações de um concurso ficam espalhadas: o agregador anuncia, a banca publica o edital em PDF, o diário
oficial registra a autorização e as retificações chegam semanas depois. Salário, escolaridade e vagas de cada
cargo quase sempre estão só numa tabela no meio do edital. Quem procura vaga numa área específica acaba abrindo
dezenas de PDFs por semana.

## O que o sistema faz

- **Coleta** de 7 fontes (agregadores, bancas e o Querido Diário), com deduplicação entre elas e histórico de
  cada mudança.
- **Lê os editais** em PDF: quadro de cargos (vagas, escolaridade, salário, jornada), cronograma, taxas e número
  do edital. Quando a leitura por regras deixa lacunas, uma **IA (Claude, em lote)** completa, e o sistema
  concilia as duas leituras sozinho.
- **Filtra por cargo**, não por concurso: perfis com salário mínimo, escolaridade, formação, UFs e áreas
  prioritárias. Separa o que é compatível do que ainda está "a confirmar".
- **Avisa** no sininho (tempo real), por Web Push e por e-mail (na hora ou num resumo diário): concurso novo
  compatível, edital publicado, inscrições abertas, retificação em favorito, prazos e provas.
- **Calendário** de inscrições e provas, com `.ics` para a agenda.
- **Revisão (admin):** fila do que a extração não identificou, com o texto do edital ao lado, sugestões da IA
  com as divergências destacadas e um interruptor para ligar/desligar a IA.

| Início | Detalhe do concurso |
|---|---|
| ![Início](docs/img/dashboard.png) | ![Detalhe](docs/img/concurso.png) |
| **Calendário** | **Revisão (admin)** |
| ![Calendário](docs/img/calendario.png) | ![Revisão](docs/img/revisao.png) |

<p align="center"><img src="docs/img/celular.png" alt="Versão para celular" width="260"> &nbsp;
<img src="docs/img/concursos-claro.png" alt="Tema claro" width="560"></p>

## Stack

**Back-end:** PHP 8.5, Laravel 13, PostgreSQL 16 (busca textual `pt_unaccent` + `pg_trgm`), Redis, Horizon
(filas), Reverb (WebSockets), Anthropic API (Message Batches) · **Front-end:** Inertia, Vue 3, TypeScript,
PrimeVue 4, Tailwind 4, PWA · **Infra:** Docker Compose, Caddy (HTTPS automático), GitHub Actions; em produção
numa VM ARM da Oracle Cloud.

## Decisões técnicas

**Autoridade dos dados.** Cada campo guarda de onde veio: agregador < edital < revisão manual. Uma coleta
posterior nunca sobrescreve o que foi lido no edital, e nada sobrescreve a correção feita à mão. A regra está
num lugar só (`DataAuthority::canOverwrite`) e vale para o merge de concursos e a sincronização de cargos.

**Coleta educada.** Toda requisição passa por um cliente que respeita o robots.txt, se identifica no
User-Agent, espera de 3 a 5 s entre requisições ao mesmo domínio (controle compartilhado entre os workers) e usa
ETag/Last-Modified. Fonte com captcha ou desafio anti-bot é **desativada com o motivo**, nunca contornada. Cada
fonte roda isolada: erro num item não para a coleta, erro numa fonte não afeta as outras.

**Leitura de editais: regras primeiro, IA para as lacunas.** O texto sai do `pdftotext -layout` e parsers
específicos leem os dois modelos de quadro de cargos mais comuns, testados com editais reais em `tests/Fixtures`.
O que as regras não conseguem vai para a IA:

- em **lote** (Message Batches API, metade do preço), com saída JSON restrita por schema;
- o PDF original só quando não há texto (escaneado) ou o quadro não foi lido;
- uma **conciliação** compara as duas leituras: lacuna é preenchida, concordância é registrada e divergência vai
  para a revisão humana com as duas versões lado a lado;
- limite diário, fila priorizada (inscrições abertas e prazo mais curto primeiro) e um interruptor no painel.
  Num teste real, 8 editais custaram cerca de US$ 1,36;
- **medida contra um gabarito conferido à mão** (`llm:eval`, sem chamar a API): em 10 editais e 306 cargos,
  as regras encontram 80% dos cargos e a IA 100%. A medida mostrou que a conciliação perdia cargos que só a IA
  lia (96%); corrigida com verificação no texto do edital, chega a 100% nesses editais
  ([avaliação](docs/avaliacao.md), com o método e as limitações).

**Filtro por cargo em dois lugares, com teste de paridade.** O mesmo filtro existe em PHP (classificação, no
domínio) e em SQL (listagem). Um teste garante que os dois dão o mesmo resultado.

**Alertas sem duplicidade.** Cada envio tem uma chave idempotente (`sha256(usuário|tipo|referência|canal)`,
única no banco); horário de silêncio adia o push; o e-mail pode ir num resumo diário.

**Arquitetura em camadas pragmática.** Domínio puro (sem Laravel), casos de uso na `Application` e portas para
tudo que sai do processo (HTTP, PDF, IA, filas, push, relógio). Consultas complexas ficam em objetos de consulta
na infraestrutura. As regras entre camadas são verificadas por teste (`tests/Unit/ArchitectureTest.php`). O
porquê de não ir à "Clean Architecture" estrita está no
[ADR 0001](docs/adr/0001-arquitetura-em-camadas-pragmatica.md).

```mermaid
flowchart LR
    F[Fontes: agregadores,<br/>bancas, diário oficial] -->|cliente educado| P[Pipeline de coleta:<br/>normaliza, deduplica,<br/>mescla, versiona]
    P --> DB[(PostgreSQL)]
    P --> D[Editais em PDF]
    D -->|regras| DB
    D -->|lacunas| IA[IA em lote] -->|conciliação| DB
    DB --> E[Eventos] --> A[Alertas: sininho,<br/>push, e-mail]
    DB --> UI[Dashboard Vue + Inertia]
```

## Qualidade

- **438 testes** (Pest, 1.543 asserções, **86,7% de cobertura**, mínimo de 85% no CI), incluindo testes de
  arquitetura e parsers testados com editais e páginas reais salvas, sem rede (`Http::preventStrayRequests()`).
- **Regras de negócio puras** (autoridade dos dados, fusão de cargos, deduplicação) testadas com tabelas de
  casos e teste de mutação (`composer mutation`).
- **E2E** com Playwright (computador e celular).
- **Análise estática por camada:** Larastan nível 6 no app, 8 na `Application` e 10 (o máximo) no `Domain`;
  estilo PER-CS (Pint) com `strict_types` obrigatório, ESLint, Prettier e `vue-tsc`.
- **Segurança das dependências:** `composer audit` e `npm audit` no CI, atualizações pelo Dependabot.
- **CI/CD** no GitHub Actions: roda tudo a cada push e, na `main`, faz o deploy em produção quando tudo passa
  (a chave do CI só consegue enviar o código e rodar o deploy).

## Rodando localmente

Pré-requisito: Docker.

```bash
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose --profile dev up -d
docker compose exec app php artisan migrate --seed   # mostra a senha do admin uma vez
docker compose exec app php artisan concursos:backfill
```

App em http://localhost:8000 · e-mails no Mailpit (http://localhost:8025). Detalhes, testes e E2E em
[docs/desenvolvimento.md](docs/desenvolvimento.md).

## Documentação

| | |
|---|---|
| [Arquitetura](docs/arquitetura.md) | diagramas C4, camadas, portas, regras verificadas por teste, PSRs |
| [ADRs](docs/adr/) (PT/EN) | [0001](docs/adr/0001-arquitetura-em-camadas-pragmatica.md) camadas pragmáticas · [0002](docs/adr/0002-autoridade-dos-dados.md) autoridade dos dados · [0003](docs/adr/0003-eventos-como-outbox.md) eventos como outbox · [0004](docs/adr/0004-deduplicacao-entre-fontes.md) deduplicação · [0005](docs/adr/0005-leitura-de-editais-regras-e-ia.md) editais: regras + IA |
| [Coleta, editais e IA](docs/coleta.md) | fontes, pipeline, leitura de PDF, IA e como criar um adapter |
| [Avaliação da leitura](docs/avaliacao.md) | regras × IA × conciliado contra gabarito: método, resultado e limitações |
| [Funcionalidades](docs/funcionalidades.md) | dashboard, filtros, calendário, revisão e alertas |
| [Desenvolvimento](docs/desenvolvimento.md) | ambiente, testes, E2E, performance |
| [Deploy e operação](docs/deploy.md) | produção com Docker, Oracle Cloud gratuita, deploy automático pelo CI, backups, push |
| [Especificação](docs/especificacao.md) | especificação original, entregue em 6 fases |

## Como foi feito

Desenvolvido com o Claude Code como par de programação, a partir da especificação em
[docs/especificacao.md](docs/especificacao.md). As decisões de produto e de arquitetura, a revisão do código e a
operação em produção são minhas. As convenções que o agente segue estão em [CLAUDE.md](CLAUDE.md).

## Licença

[MIT](LICENSE)
