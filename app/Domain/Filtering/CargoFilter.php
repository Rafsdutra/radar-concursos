<?php

declare(strict_types=1);

namespace App\Domain\Filtering;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\SalarioCampo;
use App\Domain\Normalization\TextNormalizer;

/**
 * Aplica os critérios de interesse a UM cargo (o filtro é por cargo, não por concurso).
 *
 * Mantenha em sincronia com App\Infrastructure\Persistence\ConcursoListingQuery::applyCriteria() (SQL);
 * o teste ConcursoQueryParityTest compara as duas implementações.
 *
 * Resultado:
 * - NoMatch: algo conhecido reprova (UF, escolaridade, formação específica, salário abaixo do mínimo...).
 * - AConfirmar: nada reprova, mas salário e/ou formação exigida não foram identificados.
 * - Match: tudo conhecido e aprovado.
 */
final class CargoFilter
{
    public function evaluate(CargoFacts $cargo, ConcursoFacts $concurso, FilterCriteria $criteria): FilterResult
    {
        if (! $this->localMatches($concurso, $criteria)) {
            return FilterResult::NoMatch;
        }

        if ($cargo->escolaridade !== null) {
            $aceitos = array_map(static fn(Escolaridade $e) => $e->nivelFiltro(), $criteria->escolaridades);
            if (! in_array($cargo->escolaridade->nivelFiltro(), $aceitos, true)) {
                return FilterResult::NoMatch;
            }
        }

        if ($criteria->apenasPrioritarios && ! $cargo->isPrioritario()) {
            return FilterResult::NoMatch;
        }

        if ($criteria->palavrasChave !== [] && ! $this->containsAny($cargo->nome . ' ' . $concurso->titulo, $criteria->palavrasChave)) {
            return FilterResult::NoMatch;
        }

        // Formação exigida
        $formacao = $cargo->formacao;
        $isExcecao = $criteria->formacoesExcecoes !== [] && $this->containsAny($cargo->nome, $criteria->formacoesExcecoes);
        if ($formacao !== null && ! $criteria->aceitaFormacao($formacao) && ! $isExcecao) {
            return FilterResult::NoMatch;
        }
        $formacaoConhecida = $formacao !== null || $isExcecao;

        // Salário
        $salarioConhecido = true;
        if (self::aplicaSalarioMinimo($cargo, $criteria)) {
            $value = self::effectiveSalary($cargo, $criteria);
            if ($value !== null) {
                if ($value < $criteria->salarioMinimoCentavos) {
                    return FilterResult::NoMatch;
                }
            } elseif ($cargo->salarioEstimado && $cargo->salarioMax !== null && $cargo->salarioMax < $criteria->salarioMinimoCentavos) {
                // Só há o teto da faixa do concurso, e ele já está abaixo do mínimo.
                return FilterResult::NoMatch;
            } else {
                $salarioConhecido = false;
            }
        }

        if ($formacaoConhecida && $salarioConhecido) {
            return FilterResult::Match;
        }

        return $criteria->incluirAConfirmar ? FilterResult::AConfirmar : FilterResult::NoMatch;
    }

    /** Técnico em Enfermagem não tem salário mínimo: entra com qualquer salário, até desconhecido. */
    public static function aplicaSalarioMinimo(CargoFacts $cargo, FilterCriteria $criteria): bool
    {
        return $criteria->salarioMinimoCentavos > 0 && ! $cargo->isTecEnfermagem;
    }

    /**
     * Cargo "a confirmar" que vale um alerta: há algum salário conhecido (base, total ou o teto da faixa
     * do concurso — o filtro já reprova quando ele fica abaixo do mínimo), ou o perfil não pede salário
     * mínimo para ele. Sem nenhum salário, a notícia é vaga demais para avisar (fica só na listagem).
     */
    public static function alertaAConfirmar(CargoFacts $cargo, FilterCriteria $criteria): bool
    {
        return ! self::aplicaSalarioMinimo($cargo, $criteria)
            || $cargo->salarioBase !== null || $cargo->remuneracaoTotal !== null
            || $cargo->salarioMin !== null || $cargo->salarioMax !== null;
    }

    /**
     * Valor que o filtro compara com o mínimo, conforme o campo e o modo de faixa escolhidos.
     * Null quando o salário do cargo não é conhecido (valores estimados pela faixa do concurso não contam).
     */
    public static function effectiveSalary(CargoFacts $cargo, FilterCriteria $criteria): ?int
    {
        if ($cargo->salarioEstimado) {
            return null;
        }

        $preferred = $criteria->salarioCampo === SalarioCampo::SalarioBase
            ? [$cargo->salarioBase, $cargo->remuneracaoTotal]
            : [$cargo->remuneracaoTotal, $cargo->salarioBase];

        foreach ($preferred as $v) {
            if ($v !== null) {
                return $v;
            }
        }

        return $criteria->faixaModo === FaixaSalarialModo::Maximo
            ? ($cargo->salarioMax ?? $cargo->salarioMin)
            : ($cargo->salarioMin ?? $cargo->salarioMax);
    }

    private function localMatches(ConcursoFacts $concurso, FilterCriteria $criteria): bool
    {
        if ($concurso->uf === null) {
            // Órgão federal com abrangência nacional: tem vagas em qualquer UF.
            if ($concurso->esfera !== Esfera::Federal) {
                return false;
            }
        } elseif (! in_array($concurso->uf, $criteria->ufs, true)) {
            return false;
        }

        if (! in_array($concurso->esfera, $criteria->esferas, true)) {
            return false;
        }

        if ($criteria->municipios !== [] && $concurso->esfera === Esfera::Municipal
            && ! in_array((int) $concurso->municipioId, $criteria->municipios, true)) {
            return false;
        }

        return true;
    }

    /** @param  list<string>  $terms */
    private function containsAny(string $text, array $terms): bool
    {
        $haystack = TextNormalizer::normalize($text);
        foreach ($terms as $term) {
            $term = TextNormalizer::normalize($term);
            if ($term !== '' && str_contains($haystack, $term)) {
                return true;
            }
        }

        return false;
    }
}
