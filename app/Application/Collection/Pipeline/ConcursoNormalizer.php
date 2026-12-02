<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Contracts\Geography;
use App\Domain\Concursos\Cargos\NotACargo;
use App\Domain\Concursos\Fingerprint;
use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\OrgaoClassifier;
use App\Domain\Normalization\TextNormalizer;
use Carbon\CarbonImmutable;

/** Etapa 1: normaliza UF, município, órgão, esfera, tipo e identidade (fingerprint). */
final readonly class ConcursoNormalizer
{
    public function __construct(private Geography $geography) {}

    public function normalize(RawConcurso $raw, CarbonImmutable $today): NormalizedConcurso
    {
        $uf = $this->geography->uf($raw->uf);
        $municipioId = $raw->municipioNome !== null && $uf !== null
            ? $this->geography->municipioId($raw->municipioNome, $uf)
            : null;
        $orgaoNome = OrgaoClassifier::displayName($raw->orgaoNome);
        $orgaoKey = OrgaoClassifier::canonical($orgaoNome);
        $tipo = $raw->tipo ?? TitleSignals::TIPO_CONCURSO;

        return new NormalizedConcurso(
            uf: $uf,
            municipioId: $municipioId,
            orgaoNome: $orgaoNome,
            orgaoKey: $orgaoKey,
            esfera: $raw->esfera
                ?? OrgaoClassifier::esfera($orgaoNome)
                ?? ($municipioId !== null ? Esfera::Municipal : ($uf !== null ? Esfera::Estadual : Esfera::Federal)),
            poder: OrgaoClassifier::poder($orgaoNome),
            tipo: $tipo,
            fingerprint: self::fingerprint($orgaoKey, $uf, $tipo, $raw, $today),
            cargoKeys: array_values(array_map(
                static fn(RawCargo $c) => TextNormalizer::normalize($c->nome),
                array_filter($raw->cargos, static fn(RawCargo $c) => ! NotACargo::matches($c->nome)),
            )),
        );
    }

    /** Fingerprint com o nº de edital informado (ou o do concurso, se descoberto depois). */
    public static function fingerprint(string $orgaoKey, ?string $uf, string $tipo, RawConcurso $raw, CarbonImmutable $today, ?string $numeroEdital = null): string
    {
        $numeroEdital ??= $raw->numeroEdital;

        return Fingerprint::make($orgaoKey, $uf, self::ano($raw, $today, $numeroEdital), $numeroEdital, $tipo);
    }

    private static function ano(RawConcurso $raw, CarbonImmutable $today, ?string $numeroEdital): int
    {
        $edital = Fingerprint::normalizeEdital($numeroEdital);
        if ($edital !== null) {
            return (int) explode('/', $edital)[1];
        }

        if ($raw->inscricaoInicio !== null) {
            return $raw->inscricaoInicio->year;
        }

        return $raw->inscricaoFim !== null ? $raw->inscricaoFim->year : ($raw->ano ?? $today->year);
    }
}
