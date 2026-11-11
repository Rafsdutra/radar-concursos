<?php

declare(strict_types=1);

namespace App\Domain\Concursos;

use App\Domain\Enums\ConcursoStatus;
use App\Domain\Normalization\TextNormalizer;

/**
 * Sinais extraídos de manchetes/títulos: estágio do concurso, tipo de seleção e retificação.
 */
final class TitleSignals
{
    public const string TIPO_CONCURSO = 'concurso_publico';

    public const string TIPO_SELETIVO = 'processo_seletivo';

    public static function status(string $text): ?ConcursoStatus
    {
        $t = TextNormalizer::normalize($text);

        return match (true) {
            (bool) preg_match('/\bsuspen(de|so|sa|sao)\b|\bsuspens/', $t) => ConcursoStatus::Suspenso,
            (bool) preg_match('/\bcancel|\banula/', $t) => ConcursoStatus::Cancelado,
            (bool) preg_match('/\bhomolog/', $t) => ConcursoStatus::Homologado,
            (bool) preg_match('/\b(define|escolhe|contrata|anuncia|confirma)\w* (a )?banca|banca (definida|escolhida|contratada|organizadora (e|foi) definida)/', $t) => ConcursoStatus::BancaDefinida,
            (bool) preg_match('/\bautoriza/', $t) => ConcursoStatus::Autorizado,
            (bool) preg_match('/\bcomissao|\bprevist|\bdever(a|ao)? (ter|abrir|lancar|publicar)|\bpode(ra|rao)? (ter|abrir)|\bsolicita|\bpedido|\bprepara|\bplaneja|\bem breve|\bproximo concurso|\bnovo concurso (deve|pode)/', $t) => ConcursoStatus::Previsto,
            (bool) preg_match('/\b(abre|abrem|reabre|lanca|publica|divulga|anuncia|promove|oferece|disponibiliza|retifica|prorroga|inscric|edital|seleciona|contrata|paga|tem salario|vagas)/', $t) => ConcursoStatus::EditalPublicado,
            default => null,
        };
    }

    public static function tipo(string $text): string
    {
        $t = TextNormalizer::normalize($text);
        if (preg_match('/concursos? publicos?/', $t)) {
            return self::TIPO_CONCURSO;
        }

        return preg_match('/processo seletivo|\bseletivo|\bselecao|\bpss\b|contratacao temporaria|\btemporari|\bestagi/', $t)
            ? self::TIPO_SELETIVO
            : self::TIPO_CONCURSO;
    }

    public static function isRetificacao(string $text): bool
    {
        return (bool) preg_match('/\bretific|\berrata\b/', TextNormalizer::normalize($text));
    }
}
