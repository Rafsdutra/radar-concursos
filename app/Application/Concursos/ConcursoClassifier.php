<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\InterestCriteriaRepository;
use App\Application\Filtering\FilterFacts;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Filtering\CargoFilter;
use App\Domain\Filtering\FilterCriteria;
use App\Domain\Filtering\FilterResult;
use App\Domain\Normalization\EscolaridadeParser;
use App\Domain\Normalization\FormacaoClassifier;
use App\Domain\Normalization\TecnicoEnfermagemDetector;
use App\Domain\Normalization\TiDetector;
use App\Models\Cargo;
use App\Models\Concurso;

/**
 * Recalcula, a partir dos cargos, o resultado do filtro global e os agregados do concurso
 * (vagas, maior salário, TI, busca textual, fila de revisão). Não salva o concurso.
 */
final readonly class ConcursoClassifier
{
    public function __construct(
        private CargoFilter $filter,
        private InterestCriteriaRepository $criteria,
    ) {}

    public function classify(Concurso $concurso, ?FilterCriteria $criteria = null): void
    {
        $criteria ??= $this->criteria->get();
        $concurso->loadMissing(['cargos', 'orgao', 'municipio', 'banca']);

        $anyMatch = false;
        $anyUnknown = false;
        $reasons = [];

        $concursoFacts = FilterFacts::concurso($concurso);

        foreach ($concurso->cargos as $cargo) {
            // Derivados do nome: recalculados para acompanhar melhorias dos detectores.
            $cargo->is_ti = TiDetector::isTi($cargo->nome, $cargo->area);
            $cargo->is_tec_enfermagem = ! $cargo->is_ti && TecnicoEnfermagemDetector::matches($cargo->nome);
            $cargo->escolaridade ??= EscolaridadeParser::inferFromCargo($cargo->nome);
            $cargo->formacao = $cargo->formacao_declarada
                ?? FormacaoClassifier::classify($cargo->nome, $cargo->escolaridade, $cargo->is_ti, $cargo->is_tec_enfermagem);
            $result = $this->filter->evaluate(FilterFacts::cargo($cargo), $concursoFacts, $criteria);
            $cargo->setAttribute('filter_status', $result->value);
            $cargo->matches_filter = $result === FilterResult::Match;
            if ($cargo->isDirty()) {
                $cargo->save();
            }

            $anyMatch = $anyMatch || $result === FilterResult::Match;
            $anyUnknown = $anyUnknown || $result === FilterResult::AConfirmar;

            if ($result !== FilterResult::NoMatch) {
                $facts = FilterFacts::cargo($cargo);
                if (CargoFilter::aplicaSalarioMinimo($facts, $criteria) && CargoFilter::effectiveSalary($facts, $criteria) === null) {
                    $reasons['salario_desconhecido'] = true;
                }
                if ($cargo->formacao === null) {
                    $reasons['formacao_desconhecida'] = true;
                }
                if ($cargo->escolaridade === null) {
                    $reasons['escolaridade_desconhecida'] = true;
                }
                if ($cargo->nome_normalizado === GenericCargo::KEY) {
                    $reasons['cargos_nao_identificados'] = true;
                }
            }
        }

        if ((float) $concurso->confianca < 0.5) {
            $reasons['baixa_confianca'] = true;
        }

        $concurso->matches_filter = $anyMatch;
        $concurso->has_a_confirmar = $anyUnknown;
        $concurso->has_ti = $concurso->cargos->contains(fn(Cargo $c) => $c->is_ti);
        $concurso->has_tec_enfermagem = $concurso->cargos->contains(fn(Cargo $c) => $c->is_tec_enfermagem);
        $concurso->review_reasons = array_keys($reasons);
        // Revisado manualmente: sai da fila (os motivos continuam visíveis no detalhe).
        $concurso->needs_review = $reasons !== [] && $concurso->reviewed_at === null;

        $somaVagas = (int) $concurso->cargos->sum(fn(Cargo $c) => (int) $c->vagas);
        if ($somaVagas > 0 && ($concurso->vagas_total === null || $somaVagas > $concurso->vagas_total)) {
            $concurso->vagas_total = $somaVagas;
        }

        $salarios = $concurso->cargos
            ->map(fn(Cargo $c) => max((int) $c->salario_base, (int) $c->remuneracao_total, (int) $c->salario_max, (int) $c->salario_min))
            ->push((int) $concurso->getAttribute('salario_faixa_max'))
            ->filter();
        $concurso->salario_max_centavos = $salarios->isEmpty() ? null : (int) $salarios->max();

        $concurso->search_text = implode(' ', array_filter([
            $concurso->orgao->nome,
            $concurso->titulo,
            $concurso->municipio?->nome,
            $concurso->uf,
            $concurso->banca?->nome,
            $concurso->banca?->sigla,
            $concurso->cargos->pluck('nome')->implode(' '),
        ]));
    }
}
