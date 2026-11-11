<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\Bancas;

use App\Application\Collection\DTO\RawDocument;
use App\Domain\Enums\DocumentType;
use App\Domain\Normalization\TextNormalizer;
use App\Infrastructure\Sources\Adapters\AbstractHtmlAdapter;

/**
 * Base dos sites de bancas: a página do concurso lista as publicações (PDF). O edital de
 * abertura é baixado e lido depois (fila de documentos), que preenche cargos, salários e datas.
 */
abstract class AbstractBancaAdapter extends AbstractHtmlAdapter
{
    /** Tipo do documento pelo título da publicação. */
    public static function documentType(string $title): DocumentType
    {
        $t = TextNormalizer::normalize($title);

        return match (true) {
            (bool) preg_match('/retificac|retificativ|errata|altera|prorroga|aditivo|suspen|cancel/', $t) => DocumentType::Retificacao,
            (bool) preg_match('/homolog/', $t) => DocumentType::Homologacao,
            (bool) preg_match('/resultado|gabarito|notas?\b|classifica|convoca|aprovad|recurso|inscric(ao|oes) (deferid|homolog|prelim)|local de prova|ensalamento/', $t) => DocumentType::Resultado,
            (bool) preg_match('/edital (de )?abertura|abertura das inscric|edital de concurso|edital de processo seletivo|edital n.{0,6}\d+.{0,40}abertura|^edital( n.{0,6}\d+\/\d{4})?$/', $t) => DocumentType::Edital,
            (bool) preg_match('/anexo/', $t) => DocumentType::Anexo,
            default => DocumentType::Outro,
        };
    }

    /**
     * @param  list<array{url: string, title: string}>  $links
     * @return array{0: list<RawDocument>, 1: string|null} [documentos, URL do edital de abertura]
     */
    protected function documents(array $links): array
    {
        $docs = [];
        $edital = null;
        foreach ($links as $l) {
            $type = self::documentType($l['title']);
            $docs[] = new RawDocument($l['url'], $type, mb_substr($l['title'], 0, 255));
            // O primeiro edital listado costuma ser o mais recente; a abertura é o último.
            if ($type === DocumentType::Edital) {
                $edital = $l['url'];
            }
        }

        return [$docs, $edital];
    }
}
