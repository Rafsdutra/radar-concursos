<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Domain\Enums\DataAuthority;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Cargo;
use App\Models\Concurso;

/**
 * Junta duas listas de cargos do mesmo concurso (fusão de duplicados).
 *
 * - A lista lida do edital (algum cargo com autoridade edital/manual) prevalece sobre a de quem
 *   só noticiou: os cargos que só existem na lista mais fraca saem, porque costumam ser o mesmo
 *   cargo escrito de outro jeito ("Professor Ciências" × "Professor de Ciências").
 * - Listas de mesma autoridade: união.
 * - Mesmo nome dos dois lados: fica o de maior autoridade (empate: o que já estava) e os campos
 *   vazios dele são preenchidos com os do outro.
 */
final class CargoMerger
{
    /** Campos simples que o outro lado pode preencher quando vazios. */
    private const array FILLABLE = ['vagas', 'escolaridade', 'formacao_declarada', 'jornada', 'area', 'lotacao', 'salario_texto'];

    /**
     * @param  iterable<Cargo>  $ours  cargos do concurso que fica
     * @param  iterable<Cargo>  $theirs  cargos do duplicado (salvos ou novos), passam para $keep
     */
    public function merge(Concurso $keep, iterable $ours, iterable $theirs): void
    {
        $placeholder = TextNormalizer::normalize(CargoSynchronizer::PLACEHOLDER);
        $ours = $this->byName($ours);
        $theirs = $this->byName($theirs);

        // Cargo genérico sai quando algum dos lados traz cargos de verdade; senão, fica um só
        // (os dois genéricos têm o mesmo nome e caem na regra de "mesmo nome" abaixo).
        $hasReal = $ours->keys()->merge($theirs->keys())->contains(fn(string $k) => $k !== $placeholder);
        if ($hasReal) {
            foreach ([$ours, $theirs] as $side) {
                $generic = $side->pull($placeholder);
                if ($generic?->exists) {
                    $generic->delete();
                }
            }
        }

        $oursAuthority = $this->listAuthority($ours);
        $theirsAuthority = $this->listAuthority($theirs);

        foreach ($ours as $key => $cargo) {
            if (! $theirs->has($key) && $theirsAuthority > $oursAuthority) {
                $cargo->delete();
            }
        }

        foreach ($theirs as $key => $cargo) {
            $mine = $ours->get($key);
            if ($mine === null) {
                if ($oursAuthority > $theirsAuthority) {
                    if ($cargo->exists) {
                        $cargo->delete();
                    }
                } else {
                    $this->moveTo($keep, $cargo);
                }

                continue;
            }

            [$winner, $loser] = self::authority($cargo) > self::authority($mine) ? [$cargo, $mine] : [$mine, $cargo];
            foreach (self::FILLABLE as $field) {
                if ($winner->getAttribute($field) === null && $loser->getAttribute($field) !== null) {
                    $winner->setAttribute($field, $loser->getAttribute($field));
                }
            }
            $winner->cadastro_reserva = $winner->cadastro_reserva || $loser->cadastro_reserva;
            if ($loser->exists) {
                $loser->delete();
            }
            $this->moveTo($keep, $winner);
        }
    }

    /**
     * @param  iterable<Cargo>  $cargos
     * @return \Illuminate\Support\Collection<string, Cargo>
     */
    private function byName(iterable $cargos): \Illuminate\Support\Collection
    {
        return collect($cargos)->keyBy(fn(Cargo $c) => $c->nome_normalizado);
    }

    /** @param  \Illuminate\Support\Collection<string, Cargo>  $cargos */
    private function listAuthority(\Illuminate\Support\Collection $cargos): int
    {
        return (int) $cargos->map(fn(Cargo $c) => self::authority($c))->max();
    }

    public static function authority(Cargo $cargo): int
    {
        $stamps = array_map('intval', (array) ($cargo->field_authority ?? []));

        return max([DataAuthority::Fonte->value, ...array_values($stamps)]);
    }

    private function moveTo(Concurso $keep, Cargo $cargo): void
    {
        $cargo->concurso_id = $keep->id;
        $cargo->save();
    }
}
