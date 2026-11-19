<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Authority;

use App\Domain\Enums\DataAuthority;
use Carbon\CarbonImmutable;

/**
 * Notícia antiga não desfaz notícia nova. Dentro da mesma autoridade (fonte), duas notícias do
 * mesmo concurso podem divergir — a de agosto diz 759 vagas, a de novembro diz 300 — e, como a
 * reverificação diária reprocessa as duas, "o último que escreve vence" fazia o valor alternar
 * todo dia (e alertar quem favoritou). A notícia mais antiga que a mais recente já incorporada só
 * preenche o que está vazio.
 *
 * Edital e revisão manual não entram aqui: já valem mais que qualquer notícia (DataAuthority).
 */
final class NewsOrder
{
    public static function isStale(DataAuthority $by, ?CarbonImmutable $publishedAt, ?CarbonImmutable $latestNewsAt): bool
    {
        return $by === DataAuthority::Fonte
            && $publishedAt !== null && $latestNewsAt !== null
            && $publishedAt->lt($latestNewsAt);
    }

    /** A data da notícia mais recente depois de incorporar esta. */
    public static function latest(DataAuthority $by, ?CarbonImmutable $publishedAt, ?CarbonImmutable $latestNewsAt): ?CarbonImmutable
    {
        if ($by !== DataAuthority::Fonte || $publishedAt === null) {
            return $latestNewsAt;
        }

        return $latestNewsAt === null || $publishedAt->gt($latestNewsAt) ? $publishedAt : $latestNewsAt;
    }
}
