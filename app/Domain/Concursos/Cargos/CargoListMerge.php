<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

use App\Domain\Enums\DataAuthority;

/**
 * Regras da lista de cargos de um concurso.
 *
 * Fusão de duplicados (plan):
 * - A lista lida do edital (algum cargo com autoridade edital/manual) prevalece sobre a de quem
 *   só noticiou: o que só existe na lista mais fraca sai, porque costuma ser o mesmo cargo
 *   escrito de outro jeito ("Professor Ciências" × "Professor de Ciências").
 * - Listas de mesma autoridade: união.
 * - Mesmo cargo dos dois lados: fica o de maior autoridade (empate: o que já estava), com os
 *   campos vazios completados pelo outro.
 * - O cargo genérico sai quando há cargo de verdade em algum lado; senão, fica um.
 *
 * Coleta (acceptsNew): com a lista vinda do edital, quem só noticia completa os cargos que já
 * existem, mas não acrescenta outros.
 */
final class CargoListMerge
{
    /**
     * @param  list<CargoRef>  $ours  cargos do registro que fica
     * @param  list<CargoRef>  $theirs  cargos do duplicado
     */
    public static function plan(array $ours, array $theirs): CargoMergePlan
    {
        $ours = self::byKey($ours);
        $theirs = self::byKey($theirs);
        $deleteOurs = [];
        $dropTheirs = [];

        $hasReal = array_diff([...array_keys($ours), ...array_keys($theirs)], [GenericCargo::KEY]) !== [];
        if ($hasReal) {
            if (isset($ours[GenericCargo::KEY])) {
                $deleteOurs[] = GenericCargo::KEY;
                unset($ours[GenericCargo::KEY]);
            }
            if (isset($theirs[GenericCargo::KEY])) {
                $dropTheirs[] = GenericCargo::KEY;
                unset($theirs[GenericCargo::KEY]);
            }
        }

        $oursAuthority = self::listAuthority($ours);
        $theirsAuthority = self::listAuthority($theirs);

        foreach (array_keys($ours) as $key) {
            if (! isset($theirs[$key]) && $theirsAuthority->isHigherThan($oursAuthority)) {
                $deleteOurs[] = $key;
            }
        }

        $moveTheirs = [];
        $resolved = [];
        foreach ($theirs as $key => $cargo) {
            $mine = $ours[$key] ?? null;
            if ($mine === null) {
                if ($oursAuthority->isHigherThan($theirsAuthority)) {
                    $dropTheirs[] = $key;
                } else {
                    $moveTheirs[] = $key;
                }

                continue;
            }
            $resolved[] = self::resolve($mine, $cargo);
        }

        return new CargoMergePlan($deleteOurs, $dropTheirs, $moveTheirs, $resolved);
    }

    /** Uma fonte de autoridade $by pode acrescentar cargos a uma lista com essa autoridade? */
    public static function acceptsNew(DataAuthority $listAuthority, DataAuthority $by): bool
    {
        return $by !== DataAuthority::Fonte || $listAuthority === DataAuthority::Fonte;
    }

    /** @param  iterable<CargoRef>  $cargos */
    public static function listAuthority(iterable $cargos): DataAuthority
    {
        $highest = DataAuthority::Fonte;
        foreach ($cargos as $cargo) {
            if ($cargo->stamps->highest()->isHigherThan($highest)) {
                $highest = $cargo->stamps->highest();
            }
        }

        return $highest;
    }

    private static function resolve(CargoRef $mine, CargoRef $theirs): CargoResolution
    {
        $theirsWins = $theirs->stamps->highest()->isHigherThan($mine->stamps->highest());
        [$winner, $loser] = $theirsWins ? [$theirs, $mine] : [$mine, $theirs];

        $fill = [];
        foreach ($loser->fillable as $field => $value) {
            if ($value !== null && ($winner->fillable[$field] ?? null) === null) {
                $fill[$field] = $value;
            }
        }

        return new CargoResolution($mine->key, $theirsWins, $fill, $winner->cadastroReserva || $loser->cadastroReserva);
    }

    /**
     * @param  list<CargoRef>  $cargos
     * @return array<string, CargoRef>
     */
    private static function byKey(array $cargos): array
    {
        $byKey = [];
        foreach ($cargos as $cargo) {
            $byKey[$cargo->key] = $cargo;
        }

        return $byKey;
    }
}
