<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\CargoNameJudge;
use App\Application\Contracts\CountCache;
use App\Application\Contracts\LlmSwitch;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Concursos\Cargos\UnconfirmedCargo;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DataAuthority;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Cargo;
use App\Models\Concurso;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Caso de uso: segunda camada da limpeza dos cargos. As regras (NotACargo) tiram o que certamente não é
 * cargo; o que elas não confirmam (UnconfirmedCargo: sem vaga nem salário e sem nome de ocupação) vai
 * para a IA, com a lista inteira como contexto. A IA só remove esses nomes em dúvida; cargo com vaga,
 * salário, nome de ocupação ou campo da revisão manual nunca sai por ela.
 *
 * Os nomes recusados ficam em concursos.cargos_rejeitados (a coleta não os traz de volta) e a assinatura
 * da lista em cargos_verificados_hash: o concurso só volta para a IA quando a lista muda.
 */
final readonly class ReviewCargoNames
{
    /** Concursos já encerrados não valem a chamada. */
    private const array ENCERRADOS = [ConcursoStatus::Homologado, ConcursoStatus::Cancelado];

    public function __construct(
        private CargoNameJudge $judge,
        private LlmSwitch $switch,
        private ConcursoClassifier $classifier,
        private CountCache $counts,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $dailyLimit = 100,
    ) {}

    /**
     * @param  bool  $apply  false: só pergunta e relata, sem remover nem marcar como verificado
     * @return array{status: string, checked: int, removed: list<array{concurso_id: int, nome: string}>}
     *               status: disabled | limit | done | failed
     */
    public function __invoke(int $limit, bool $apply = true): array
    {
        $result = ['status' => 'done', 'checked' => 0, 'removed' => []];
        if (! $this->switch->isOn()) {
            return [...$result, 'status' => 'disabled'];
        }
        $now = CarbonImmutable::instance($this->clock->now());
        $remaining = min($limit, $this->dailyLimit - Concurso::query()->where('cargos_verificados_em', '>=', $now->startOfDay())->count());
        if ($remaining <= 0) {
            return [...$result, 'status' => 'limit'];
        }

        foreach ($this->candidates() as $concurso) {
            if ($result['checked'] >= $remaining) {
                break;
            }
            $emDuvida = self::emDuvida($concurso);
            $hash = self::hash($concurso);
            if ($emDuvida === [] || $hash === $concurso->cargos_verificados_hash) {
                continue;
            }

            try {
                $verdict = $this->judge->judge(
                    trim($concurso->titulo . ' — ' . ($concurso->orgao->nome ?? '')),
                    array_values(array_map(static fn(Cargo $c) => $c->nome, $concurso->cargos->all())),
                    array_values(array_map(static fn(Cargo $c) => $c->nome, $emDuvida)),
                );
            } catch (Throwable $e) {
                $this->logger->warning('cargos.review.failed', ['concurso_id' => $concurso->id, 'error' => $e->getMessage()]);

                return [...$result, 'status' => 'failed'];
            }
            $result['checked']++;
            if ($verdict === null) {
                $this->logger->warning('cargos.review.unusable', ['concurso_id' => $concurso->id]);

                continue;
            }

            $recusados = array_flip(array_map(TextNormalizer::normalize(...), $verdict->naoSaoCargos));
            $remover = array_values(array_filter($emDuvida, static fn(Cargo $c) => isset($recusados[TextNormalizer::normalize($c->nome)])));
            foreach ($remover as $cargo) {
                $result['removed'][] = ['concurso_id' => $concurso->id, 'nome' => $cargo->nome];
            }
            $this->logger->info('cargos.review.checked', [
                'concurso_id' => $concurso->id, 'em_duvida' => count($emDuvida), 'removidos' => array_map(static fn(Cargo $c) => $c->nome, $remover),
                'model' => $verdict->model, 'input_tokens' => $verdict->inputTokens, 'output_tokens' => $verdict->outputTokens,
            ]);
            if ($apply) {
                $this->apply($concurso, $remover, $now);
            }
        }

        return $result;
    }

    /** @return iterable<Concurso> */
    private function candidates(): iterable
    {
        return Concurso::query()
            ->whereNotIn('status', array_map(static fn(ConcursoStatus $s) => $s->value, self::ENCERRADOS))
            ->with(['cargos', 'orgao', 'municipio', 'banca'])
            ->orderByDesc('id')
            ->lazyById(100);
    }

    /** @return list<Cargo> os cargos que as regras não confirmam, sem os da revisão manual */
    private static function emDuvida(Concurso $concurso): array
    {
        return array_values($concurso->cargos->filter(static function (Cargo $cargo): bool {
            $manual = in_array(DataAuthority::Manual->value, (array) ($cargo->field_authority ?? []), true);

            return ! $manual && UnconfirmedCargo::matches($cargo->nome, $cargo->temVagaOuSalario());
        })->all());
    }

    /** Assinatura da lista de cargos: muda quando entra ou sai um nome. */
    private static function hash(Concurso $concurso): string
    {
        $names = $concurso->cargos->map(static fn(Cargo $c) => TextNormalizer::normalize($c->nome))->sort()->values()->all();

        return hash('sha256', implode("\n", $names));
    }

    /** @param  list<Cargo>  $remover */
    private function apply(Concurso $concurso, array $remover, CarbonImmutable $now): void
    {
        if ($remover !== []) {
            $ids = array_map(static fn(Cargo $c) => $c->id, $remover);
            Cargo::query()->whereIn('id', $ids)->delete();
            $concurso->cargos_rejeitados = array_values(array_unique([
                ...$concurso->rejectedCargoKeys(),
                ...array_map(static fn(Cargo $c) => TextNormalizer::normalize($c->nome), $remover),
            ]));
            $concurso->load('cargos');
            if ($concurso->cargos->isEmpty()) {
                $concurso->cargos()->create(['nome' => GenericCargo::NAME, 'confianca' => 0.3]);
                $concurso->load('cargos');
            }
            $this->classifier->classify($concurso);
            $this->counts->bump(CountCache::CONCURSOS);
        }
        $concurso->cargos_verificados_hash = self::hash($concurso);
        $concurso->cargos_verificados_em = $now;
        $concurso->save();
    }
}
