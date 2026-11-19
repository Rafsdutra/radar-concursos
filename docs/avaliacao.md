# Avaliação da leitura de editais

[← README](../README.md)

Quanto a leitura de editais acerta, medida contra um gabarito conferido à mão, em três versões:

- **Regras:** os parsers (`pdftotext -layout` + leitura do quadro de cargos, cronograma e taxas).
- **IA:** a resposta guardada da Anthropic (Message Batches, saída JSON por schema).
- **Conciliado:** o que o usuário vê. É o caminho de produção (regras com autoridade de edital, depois a
  conciliação com a IA, [ADR 0005](adr/0005-leitura-de-editais-regras-e-ia.md)), executado numa transação
  que é desfeita no fim.

```bash
docker compose exec app php artisan llm:eval            # tabela no terminal
docker compose exec app php artisan llm:eval --erros    # exemplos de cada erro
docker compose exec app php artisan llm:eval ipe        # um edital
```

A avaliação **não chama a API**: usa a resposta da IA guardada em `tests/Fixtures/eval/<edital>/ia.json`.
Mudou um parser ou a conciliação? Rode de novo e compare.

## Resultado (16/11/2026)

10 editais, 306 cargos.

| | Regras | IA | Conciliado (antes) | Conciliado |
|---|---|---|---|---|
| Cargos encontrados | 80% (244/306) | 100% (306/306) | 96% (295/306) | 100% (306/306) |
| Cargos lidos que existem | 97% (244/252) | 100% (306/306) | 98% (295/301) | 100% (306/306) |
| Nome igual ao do edital (dos encontrados) | 98% (239/244) | 100% (306/306) | — | 100% (306/306) |
| Vagas | 80% (244/306) | 100% (306/306) | 96% (295/306) | 100% (306/306) |
| Escolaridade | 79% (243/306) | 100% (305/306) | 96% (294/306) | 100% (305/306) |
| Salário | 79% (243/306) | 100% (306/306) | 96% (294/306) | 100% (305/306) |
| Jornada | 80% (242/304) | 100% (304/304) | 96% (293/304) | 100% (304/304) |
| Nº do edital | 100% (10/10) | 100% (10/10) | 100% (10/10) | 100% (10/10) |
| Início das inscrições | 40% (4/10) | 80% (8/10) | 100% (10/10) | 100% (10/10) |
| Fim das inscrições | 30% (3/10) | 80% (8/10) | 90% (9/10) | 90% (9/10) |
| Data da prova | 30% (3/10) | 80% (8/10) | 100% (10/10) | 100% (10/10) |
| Taxa mínima | 90% (9/10) | 100% (10/10) | 100% (10/10) | 100% (10/10) |
| Taxa máxima | 90% (9/10) | 100% (10/10) | 100% (10/10) | 100% (10/10) |
| Divergências para revisão | | | 24 | 3 |

"Conciliado (antes)" é a conciliação antes das correções descritas abaixo. O que sobra no conciliado são as
divergências reais entre regras e IA, mandadas para a revisão humana (o salário e a escolaridade de Teutônia,
o fim das inscrições do IFMA), como deveria ser. Das 24 divergências, 7 eram falsas: a conciliação comparava
o vencimento lido pelas regras com a remuneração total (com gratificação) lida pela IA; agora compara base
com base e total com total.

| Edital | Regras: cargos / salário | IA: cargos / salário | Conciliado: cargos / salário |
|---|---|---|---|
| agua-de-ivoti ✂️ | 100% / 100% | 100% / 100% | 100% / 100% |
| esteio-01-2026 ✂️ | 100% / 100% | 100% / 100% | 100% / 100% |
| esteio-02-2026 ✂️ | 85% / 85% | 100% / 100% | 100% / 100% |
| ifma-ebtt ✂️ | 0% / 0% | 100% / 100% | 100% / 100% |
| ipe ✂️ | 96% / 96% | 100% / 100% | 100% / 100% |
| ivoti ✂️ | 100% / 100% | 100% / 100% | 100% / 100% |
| nao-me-toque | 0% / 0% | 100% / 100% | 100% / 100% |
| nova-boa-vista ✂️ | 96% / 96% | 100% / 100% | 100% / 100% |
| sao-leopoldo ✂️ | 100% / 100% | 100% / 100% | 100% / 100% |
| teutonia ✂️ | 100% / 97% | 100% / 100% | 100% / 97% |

✂️ = a IA recebeu só os primeiros 200 mil caracteres do texto (9 de 10 editais).

> **Atenção ao ler o 100%:** a correção da conciliação foi ajustada olhando estes mesmos 10 editais. O número
> mostra que ela resolve os casos que motivaram a mudança sem piorar os outros campos; não é uma estimativa
> para editais novos. A medida independente vem com editais que entrarem no conjunto depois da correção.

## O que a avaliação mostrou

1. **A conciliação perdia cargos que só a IA encontrou — corrigido.** Quando as regras já tinham lido uma
   lista, o cargo que só a IA trazia ia para a revisão como "Cargo não lido pelas regras", em vez de entrar.
   Era uma proteção contra cargo inventado, mas aqui a IA não inventou nenhum (100% dos cargos dela existem),
   e a proteção custou 11 cargos certos: lotações de Agente Comunitário de Saúde (Esteio 02/2026, Ipê) e o
   Nutricionista de Nova Boa Vista. A correção troca o bloqueio por **verificação no texto do edital**
   (`CargoName::foundIn`: todas as palavras do nome perto umas das outras, porque o quadro quebra o nome em
   várias linhas); sem evidência, ou em PDF escaneado, continua indo para a revisão.

   A métrica de nome exato revelou um segundo defeito, que a de "cargos encontrados" escondia: o cargo da IA
   casava, por nome contido, com um pedaço de linha das regras ("**Galvani** Agente de Combate às Endemias") e
   o nome com sobra ficava. Agora o nome das regras com palavras que são de outros cargos da lista adota o da
   IA, e o cargo das regras que é pedaço de um cargo da IA, ou mistura de dois ("Esperança Agente Comunitário
   de Saúde UBS Caic"), sai — nunca um cargo revisado à mão.
2. **As regras falham por modelo de quadro, não aos poucos.** Ou leem o quadro inteiro (5 editais com 100%)
   ou não leem: Não-Me-Toque e IFMA (0%) têm modelos de tabela que os parsers não conhecem. Os erros
   parciais vêm de nomes que quebram em várias linhas (Esteio 02/2026: "de Votorantim" virou um cargo) e de
   valores vizinhos (a taxa de R$ 160 lida como salário em Teutônia).
3. **A IA é melhor nos cargos e pior no cronograma.** Encontrou os 306 cargos e só deixou uma escolaridade em
   branco ("Ser alfabetizado", em Teutônia). Nas datas, deixou
   duas vezes o cronograma sem ler (Ipê e Teutônia), que as regras leram — por isso, nas datas, o conciliado
   (90% a 100%) passa as duas versões. O erro restante é o IFMA: as regras tomaram o fim do pagamento da taxa
   como fim das inscrições, e a divergência com a IA foi para a revisão.
4. **O texto truncado não custou acerto aqui.** Nos editais do conjunto (La Salle, Objetiva, IFMA) o quadro de
   cargos e o cronograma ficam no começo do edital. Em banca que põe o quadro num anexo no fim, o corte em
   200 mil caracteres perderia os cargos: vale um teste específico antes de aumentar o volume.

## Como o gabarito foi feito

O gabarito (`esperado.json`) foi conferido no texto do edital, não copiado de uma das leituras:

1. `llm:eval --rascunho` junta as duas leituras: onde concordam, o valor entra; onde só uma leu, entra
   marcado com a origem; onde divergem, fica **nulo** com as duas versões em `_conferir`.
2. Cada divergência e cada cargo de uma leitura só foi resolvido olhando a linha do quadro no edital. As
   decisões ficam registradas em `notas` (ex.: "valor corrigido pelo Edital 003/2026, nota 9").
3. Onde as leituras concordavam: o número de linhas do quadro foi comparado com o de cargos, salários,
   datas e taxas foram procurados no texto, e vagas, escolaridade e jornada foram conferidas por amostragem.
4. Campo que o texto não permite decidir fica nulo e fora da conta (ex.: jornada alterada por retificação
   em que o texto extraído mostra o valor antigo e o novo sem indicar qual vale).

**Convenções:** o salário é o vencimento básico (o que o sistema mostra); "só cadastro reserva" vale 0 vagas,
seja lido como 0 ou como vazio; jornada compara as horas ("40 horas semanais" = "40h"); cada lotação com
vagas próprias é um cargo; o nome do cargo casa por igualdade ou por nome contido único.

## Limitações

- **Amostra pequena e enviesada.** São 10 editais de 3 organizadores (7 La Salle, 2 Objetiva, 1 IFMA), e todos
  foram para a IA justamente porque as regras deixaram lacunas. A taxa de acerto das regras na população de
  editais é maior do que a mostrada aqui.
- **Correção ajustada no próprio conjunto.** Ver o aviso acima: falta um conjunto separado para medir a
  conciliação em editais que não orientaram as regras dela.
- **Erro comum às duas leituras.** Onde regras e IA concordam, o gabarito foi conferido por contagem, busca
  no texto e amostragem, não linha a linha. Um erro idêntico nas duas leituras pode ter passado.
- **Custo.** As respostas guardadas usaram em média ~89 mil tokens de entrada e ~3,8 mil de saída por edital
  (`claude-opus-5-5`, Message Batches); o uso de cada caso está em `caso.json`.

## Como incluir um edital

1. Crie `tests/Fixtures/eval/<nome>/` com `edital.txt.gz` (texto do `pdftotext -layout`), `ia.json` (resposta
   da IA) e `caso.json` (origem e `ia_meta`).
2. `php artisan llm:eval <nome> --rascunho` e confira o rascunho no edital.
3. Salve como `esperado.json`, com as decisões em `notas`. Sem `esperado.json`, o edital fica fora da conta.
