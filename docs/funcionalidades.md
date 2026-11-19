# Funcionalidades

[← README](../README.md)

## Dashboard

- **Início:** números do perfil padrão (novos em 24 h/7 dias, inscrições abertas, prazos da semana, salário a confirmar,
  favoritos), próximos prazos, favoritos e compatíveis por UF.
- **Concursos:** abas *Compatíveis* (todos os critérios do perfil), *Salário a confirmar* (o resto bate, mas o salário do
  cargo não foi identificado) e *Todos*. Filtros e ordenação ficam na URL (dá para salvar/compartilhar o link).
- **Detalhe:** cargos com o resultado do filtro, datas, links, linha do tempo de eventos, fontes e acompanhamento pessoal
  (favorito, interessado/inscrito/descartado, anotações). Descartados somem da listagem.
- **Perfis de filtro:** cada usuário tem um ou mais; o padrão vale para a listagem e o início. Prévia ao vivo do número de
  concursos ao editar.
- **Calendário:** abertura e fim das inscrições e provas do mês (compatíveis com o perfil, favoritos ou
  "inscrito"); grade no computador, lista por dia no celular. Cada concurso tem um `.ics` para a agenda.
- **Admin → Revisão:** fila dos concursos com extração incompleta (salário, formação, escolaridade, cargos
  ou baixa confiança), com o texto do edital ao lado. A correção manual tira o concurso da fila e nunca é
  sobrescrita. Também cadastra um concurso pela URL do edital e aplica/descarta sugestões do LLM.
- **Admin → Critérios globais:** definem `matches_filter`, a fila de revisão e o perfil inicial de novos usuários; salvar
  reclassifica tudo em fila.

O filtro por cargo existe em PHP (`CargoFilter`, usado na classificação) e em SQL (`ConcursoQuery`, usado na listagem);
`tests/Feature/Listing/ConcursoQueryParityTest.php` garante que os dois concordam.

## Alertas

- **Eventos → alertas** (`DispatchConcursoEvents`, a cada 5 min e logo após cada coleta com novidades):
  - *Novo concurso compatível* com algum perfil com alerta ligado (TI e Técnico em Enfermagem com destaque).
  - *Novo concurso (a confirmar)*: nada reprova, mas o salário ou a formação dos cargos ainda não foram
    identificados — típico da notícia de um concurso grande, que sai antes do edital. Só para perfis com
    "incluir a confirmar" ligado, e só se o teto da faixa salarial alcança o mínimo do perfil.
  - *Edital publicado* e *Inscrições abertas* (compatíveis, a confirmar ou favoritos).
  - *Alteração em favorito* (datas, prova, salário, vagas, retificação, status).
  - Um alerta por concurso e usuário por lote; eventos com mais de 48 h (`ALERTS_MAX_EVENT_AGE_HOURS`) são só marcados.
- **Lembretes** (08:00): prazo de inscrição para favoritos/interessados e prova para inscritos, nos dias escolhidos (padrão 7, 3, 1).
- **Falha em fonte:** admins são avisados na primeira falha da sequência ou quando a fonte é desativada.
- **Canais:** sininho (`database` + Reverb em tempo real), Web Push (PWA, VAPID) e e-mail. O e-mail pode sair na hora ou no
  resumo diário (no horário do usuário, padrão 07:00). Push no horário de silêncio é adiado até o fim do silêncio.
- **Idempotência:** `notification_deliveries.idempotency_key` = sha256(usuário|tipo|referência|canal), única.
- **Chaves VAPID:** `php artisan webpush:vapid` (grava no `.env`). No iPhone o push só funciona com a PWA na tela de início.
- **Comandos manuais:** `alerts:dispatch`, `alerts:reminders`, `alerts:digest --force`. Os e-mails de desenvolvimento
  aparecem no Mailpit (http://localhost:8025).

