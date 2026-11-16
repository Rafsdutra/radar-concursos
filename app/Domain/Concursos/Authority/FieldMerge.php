<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Authority;

use App\Domain\Enums\DataAuthority;

/**
 * Regras de autoridade dos dados (fonte < edital < revisão manual) para campos simples.
 *
 * - incorporate(): informação nova de uma fonte. Valor não nulo entra se quem informa tem
 *   autoridade igual ou maior que a de quem definiu o campo (a notícia de hoje corrige a de
 *   ontem, mas não o edital).
 * - combine(): fusão de dois registros duplicados. Fica o valor de maior autoridade; no empate,
 *   o que já estava; campo vazio é sempre preenchido.
 */
final class FieldMerge
{
    /**
     * @param  array<string, mixed>  $incoming  campo => valor (nulo = a fonte não informou)
     */
    public static function incorporate(AuthorityStamps $stamps, array $incoming, DataAuthority $by): FieldMergeResult
    {
        $changes = [];
        foreach ($incoming as $field => $value) {
            if ($value !== null && $by->overrides($stamps->of($field))) {
                $changes[$field] = $value;
                $stamps = $stamps->stamp($field, $by);
            }
        }

        return new FieldMergeResult($changes, $stamps);
    }

    /**
     * @param  array<string, mixed>  $ours  valores do registro que fica
     * @param  array<string, mixed>  $theirs  valores do duplicado
     */
    public static function combine(array $ours, AuthorityStamps $oursStamps, array $theirs, AuthorityStamps $theirsStamps): FieldMergeResult
    {
        $changes = [];
        $stamps = $oursStamps;
        foreach ($theirs as $field => $value) {
            if ($value === null) {
                continue;
            }
            $theirsAuthority = $theirsStamps->of($field);
            if (($ours[$field] ?? null) === null || $theirsAuthority->isHigherThan($oursStamps->of($field))) {
                $changes[$field] = $value;
                $stamps = $stamps->stamp($field, $theirsAuthority);
            }
        }

        return new FieldMergeResult($changes, $stamps);
    }
}
