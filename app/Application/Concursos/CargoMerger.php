<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Domain\Concursos\Authority\AuthorityStamps;
use App\Domain\Concursos\Cargos\CargoListMerge;
use App\Domain\Concursos\Cargos\CargoName;
use App\Domain\Concursos\Cargos\CargoRef;
use App\Models\Cargo;
use App\Models\Concurso;

/**
 * Aplica na persistência a fusão de duas listas de cargos decidida por
 * {@see CargoListMerge::plan()} (as regras estão lá, no domínio).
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
        $ours = collect($ours)->keyBy(fn(Cargo $c) => CargoName::identity($c->nome_normalizado));
        $theirs = collect($theirs)->keyBy(fn(Cargo $c) => CargoName::identity($c->nome_normalizado));

        $plan = CargoListMerge::plan(
            array_values($ours->map(self::ref(...))->all()),
            array_values($theirs->map(self::ref(...))->all()),
        );

        foreach ($plan->deleteOurs as $key) {
            $ours->get($key)?->delete();
        }
        foreach ($plan->dropTheirs as $key) {
            self::discard($theirs->get($key));
        }
        foreach ($plan->moveTheirs as $key) {
            self::moveTo($keep, $theirs->get($key));
        }
        foreach ($plan->resolved as $resolution) {
            [$winner, $loser] = $resolution->theirsWins
                ? [$theirs->get($resolution->key), $ours->get($resolution->key)]
                : [$ours->get($resolution->key), $theirs->get($resolution->key)];
            self::discard($loser);
            if ($winner !== null) {
                $winner->forceFill($resolution->fill);
                $winner->cadastro_reserva = $resolution->cadastroReserva;
                self::moveTo($keep, $winner);
            }
        }
    }

    public static function ref(Cargo $cargo): CargoRef
    {
        return new CargoRef(
            key: CargoName::identity($cargo->nome_normalizado),
            stamps: self::stamps($cargo),
            fillable: array_combine(self::FILLABLE, array_map(fn(string $f) => $cargo->getAttribute($f), self::FILLABLE)),
            cadastroReserva: (bool) $cargo->cadastro_reserva,
        );
    }

    public static function stamps(Cargo $cargo): AuthorityStamps
    {
        return AuthorityStamps::fromArray((array) ($cargo->field_authority ?? []));
    }

    private static function discard(?Cargo $cargo): void
    {
        if ($cargo?->exists) {
            $cargo->delete();
        }
    }

    private static function moveTo(Concurso $keep, ?Cargo $cargo): void
    {
        if ($cargo !== null) {
            $cargo->concurso_id = $keep->id;
            $cargo->save();
        }
    }
}
