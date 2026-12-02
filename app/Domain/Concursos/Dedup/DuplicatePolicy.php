<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Dedup;

use App\Domain\Concursos\Cargos\CargoName;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Concursos\Fingerprint;
use App\Domain\Normalization\OrgaoClassifier;

/**
 * Decide qual candidato (se algum) é o mesmo concurso que chegou.
 *
 * Reprovam na hora: tipos diferentes (concurso × processo seletivo), prefeituras/câmaras de
 * lugares diferentes, outra página da mesma banca, números de edital diferentes ou fim de
 * inscrição a mais de 60 dias. Órgão pouco parecido só passa com a mesma assinatura (data da prova e
 * teto salarial iguais). Entre os demais, pontua similaridade
 * do órgão, sobreposição de cargos (Jaccard), mesma data de fim e mesmo edital.
 */
final class DuplicatePolicy
{
    public const float MIN_ORGAO_SIMILARITY = 0.55;

    public const float MIN_SCORE = 0.6;

    /** @param  list<DuplicateCandidate>  $candidates */
    public function best(IncomingConcurso $incoming, array $candidates): ?DuplicateCandidate
    {
        $best = null;
        $bestScore = 0.0;
        foreach ($candidates as $candidate) {
            $score = $this->score($incoming, $candidate);
            if ($score !== null && $score > $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        return $bestScore >= self::MIN_SCORE ? $best : null;
    }

    public function score(IncomingConcurso $in, DuplicateCandidate $c): ?float
    {
        // Mesma data de prova e mesmo teto salarial ou edital (na mesma UF, que a busca já garante): é
        // o mesmo concurso mesmo com o órgão escrito de outro jeito ("SEAD MA" × "Secretaria de Estado
        // da Administração" × "Unificado Maranhão"). Os vetos abaixo continuam valendo.
        $signature = self::sameSignature($in, $c);
        if ($c->tipo !== $in->tipo || ($c->orgaoSimilarity < self::MIN_ORGAO_SIMILARITY && ! $signature)) {
            return null;
        }

        // Prefeitura/câmara: o lugar decide. "Novo Xingu" × "Novo Cabrais" e "São José" ×
        // "São José dos Pinhais" são parecidos no trigrama, mas são outros municípios.
        if (OrgaoClassifier::municipalParts($in->orgaoKey) !== null
            && OrgaoClassifier::municipalParts($c->orgaoKey) !== null
            && $in->orgaoKey !== $c->orgaoKey) {
            return null;
        }

        // Numa banca cada página é um concurso: outra página da mesma fonte é outro concurso.
        if ($in->exclusiveSourceId !== null && in_array($in->exclusiveSourceId, $c->sourceIds, true)) {
            return null;
        }

        $a = Fingerprint::normalizeEdital($in->numeroEdital);
        $b = Fingerprint::normalizeEdital($c->numeroEdital);
        if ($a !== null && $b !== null && $a !== $b) {
            return null;
        }

        if ($in->inscricaoFim !== null && $c->inscricaoFim !== null && abs($in->inscricaoFim->diffInDays($c->inscricaoFim)) > 60) {
            return null;
        }

        $score = max($c->orgaoSimilarity, $signature ? self::MIN_ORGAO_SIMILARITY : 0.0) * 0.6;
        if ($signature) {
            $score += 0.3;
        }

        // Sobreposição de cargos (Jaccard). Sem cargos de um dos lados: neutro.
        [$existing, $incoming] = [self::cargoIdentities($c->cargoKeys), self::cargoIdentities($in->cargoKeys)];
        if ($existing === [] || $incoming === []) {
            $score += 0.15;
        } else {
            $inter = count(array_intersect($existing, $incoming));
            $union = count(array_unique([...$existing, ...$incoming]));
            $score += 0.3 * ($union > 0 ? $inter / $union : 0);
        }

        if ($in->inscricaoFim !== null && $c->inscricaoFim !== null && $in->inscricaoFim->isSameDay($c->inscricaoFim)) {
            $score += 0.1;
        }
        if ($a !== null && $a === $b) {
            $score += 0.2;
        }

        return $score;
    }

    /**
     * Mesma data de prova e, além dela, o mesmo teto salarial ou o mesmo número de edital (o teto
     * nem sempre bate: uma fonte escreve "até R$ 14,9 mil", outra R$ 14.950,78).
     */
    /**
     * Cargos pela identidade (siglas por extenso), sem o genérico e sem repetidos.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private static function cargoIdentities(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            if ($key !== GenericCargo::KEY) {
                $out[CargoName::identity($key)] = true;
            }
        }

        return array_map(strval(...), array_keys($out));
    }

    public static function sameSignature(IncomingConcurso $in, DuplicateCandidate $c): bool
    {
        if ($in->dataProva === null || $c->dataProva === null || ! $in->dataProva->isSameDay($c->dataProva)) {
            return false;
        }
        $edital = Fingerprint::normalizeEdital($in->numeroEdital);

        return ($in->salarioFaixaMax !== null && $in->salarioFaixaMax === $c->salarioFaixaMax)
            || ($edital !== null && $edital === Fingerprint::normalizeEdital($c->numeroEdital));
    }
}
