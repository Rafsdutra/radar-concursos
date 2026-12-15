<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Duplicates;

/**
 * Sinais de que dois concursos do mesmo órgão são o mesmo certame: mesmo edital, mesma data de prova,
 * mesmo fim de inscrições ou metade dos cargos em comum. Editais diferentes encerram a conversa.
 * O tipo não entra: a duplicata típica é a mesma notícia lida como concurso numa fonte e como
 * processo seletivo em outra.
 */
final class DuplicateSignals
{
    public const string EDITAL = 'edital';

    public const string PROVA = 'prova';

    public const string FIM = 'fim';

    public const string CARGOS = 'cargos';

    /** @return list<string> vazio quando não há sinal suficiente */
    public static function between(DuplicateProfile $a, DuplicateProfile $b): array
    {
        if ($a->edital !== null && $b->edital !== null && $a->edital !== $b->edital) {
            return [];
        }

        $comuns = self::commonCargos($a, $b);
        $menor = min(count($a->cargos), count($b->cargos));
        $signals = array_keys(array_filter([
            self::EDITAL => $a->edital !== null && $a->edital === $b->edital,
            self::PROVA => $a->prova !== null && $a->prova === $b->prova,
            self::FIM => $a->fim !== null && $a->fim === $b->fim,
            self::CARGOS => $menor > 0 && $comuns / $menor >= 0.5,
        ]));

        // Um cargo só em comum ("Professor") não diz nada sozinho.
        if ($signals === [self::CARGOS] && $comuns < 2) {
            return [];
        }

        return $signals;
    }

    public static function commonCargos(DuplicateProfile $a, DuplicateProfile $b): int
    {
        return count(array_intersect(array_unique($a->cargos), array_unique($b->cargos)));
    }
}
