<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Application\Concursos\ChangeRecorder;
use App\Application\Concursos\ConcursoClassifier;
use App\Application\Contracts\CountCache;
use App\Application\Contracts\TransactionRunner;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Enums\DataAuthority;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\User;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Revisão manual: o que o revisor informa tem a maior autoridade (nenhuma coleta posterior
 * sobrescreve). Reclassifica o concurso e registra as mudanças (que podem gerar alertas).
 */
final readonly class SaveReview
{
    public function __construct(
        private ConcursoClassifier $classifier,
        private ChangeRecorder $changes,
        private TransactionRunner $transactions,
        private ClockInterface $clock,
        private CountCache $counts,
    ) {}

    public function __invoke(Concurso $concurso, ReviewData $data, User $reviewer): void
    {
        $kept = array_filter($data->cargos, static fn(CargoReviewData $c) => ! $c->remove);
        if ($kept === []) {
            throw new BusinessRuleViolation('O concurso precisa de pelo menos um cargo.');
        }
        if ($data->inscricaoInicio !== null && $data->inscricaoFim !== null && $data->inscricaoInicio->gt($data->inscricaoFim)) {
            throw new BusinessRuleViolation('O início das inscrições é posterior ao fim.');
        }

        $now = CarbonImmutable::instance($this->clock->now());
        $this->transactions->run(function () use ($concurso, $data, $reviewer, $now): void {
            $concurso->refresh();
            $before = $this->changes->snapshot($concurso);
            $manual = DataAuthority::Manual;

            /** @var array<string, int> $stamps */
            $stamps = (array) ($concurso->field_authority ?? []);
            $fields = [
                'inscricao_inicio' => $data->inscricaoInicio?->toDateString(),
                'inscricao_fim' => $data->inscricaoFim?->toDateString(),
                'data_prova' => $data->dataProva?->toDateString(),
                'numero_edital' => $data->numeroEdital,
                'vagas_total' => $data->vagasTotal,
            ];
            foreach ($fields as $field => $value) {
                $concurso->setAttribute($field, $value);
                $stamps = $manual->stamp($stamps, $field);
            }
            $concurso->field_authority = $stamps;

            $this->cargos($concurso, $data->cargos);

            if ($data->markReviewed) {
                $concurso->reviewed_at = $now;
                $concurso->reviewed_by = $reviewer->id;
            }
            $concurso->save();
            $concurso->unsetRelation('cargos');
            $this->classifier->classify($concurso);
            $concurso->save();

            $this->changes->record($concurso, $before, $now);
        }, "concurso:{$concurso->id}");
        $this->counts->bump(CountCache::CONCURSOS);
    }

    /** @param  list<CargoReviewData>  $rows */
    private function cargos(Concurso $concurso, array $rows): void
    {
        $existing = $concurso->cargos()->get()->keyBy('id');
        $manual = DataAuthority::Manual;

        foreach ($rows as $row) {
            $cargo = $row->id !== null ? $existing->get($row->id) : null;
            if ($row->remove) {
                $cargo?->delete();

                continue;
            }
            $cargo ??= new Cargo(['concurso_id' => $concurso->id]);

            $hasSalary = $row->salarioBase !== null || $row->remuneracaoTotal !== null;
            $cargo->fill([
                'nome' => mb_substr($row->nome, 0, 255),
                'escolaridade' => $row->escolaridade,
                'formacao_declarada' => $row->formacao,
                'vagas' => $row->vagas,
                'cadastro_reserva' => $row->cadastroReserva,
                'salario_base' => $row->salarioBase,
                'remuneracao_total' => $row->remuneracaoTotal,
                'jornada' => $row->jornada,
            ]);
            if ($hasSalary) {
                $cargo->fill(['salario_min' => null, 'salario_max' => null, 'salario_estimado' => false]);
            }
            $cargo->salario_desconhecido = ! $hasSalary && ($cargo->salario_min === null && $cargo->salario_max === null);
            $cargo->confianca = '1.00';

            $stamps = (array) ($cargo->field_authority ?? []);
            foreach (['vagas', 'escolaridade', 'formacao', 'salario', 'jornada'] as $field) {
                $stamps = $manual->stamp($stamps, $field);
            }
            $cargo->field_authority = $stamps;
            $cargo->save();
        }

        // Cargo genérico some quando há cargos de verdade.
        $placeholder = TextNormalizer::normalize(CargoSynchronizer::PLACEHOLDER);
        if ($concurso->cargos()->where('nome_normalizado', '!=', $placeholder)->exists()) {
            $concurso->cargos()->where('nome_normalizado', $placeholder)->delete();
        }
    }
}
