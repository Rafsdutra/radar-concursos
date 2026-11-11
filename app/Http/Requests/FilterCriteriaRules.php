<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\Formacao;
use App\Domain\Enums\SalarioCampo;
use App\Domain\Filtering\FilterCriteria;
use Illuminate\Validation\Rule;

/**
 * Regras de validação dos critérios de filtro (perfis e critérios globais).
 * Salário mínimo vem em reais do formulário e é guardado em centavos.
 */
final class FilterCriteriaRules
{
    /** @return array<string, mixed> */
    public static function rules(string $prefix = 'criteria'): array
    {
        return [
            "{$prefix}" => ['required', 'array'],
            "{$prefix}.ufs" => ['required', 'array', 'min:1'],
            "{$prefix}.ufs.*" => ['string', 'size:2', 'exists:ufs,sigla'],
            "{$prefix}.escolaridades" => ['required', 'array', 'min:1'],
            "{$prefix}.escolaridades.*" => [Rule::in(Escolaridade::values())],
            "{$prefix}.esferas" => ['required', 'array', 'min:1'],
            "{$prefix}.esferas.*" => [Rule::in(Esfera::values())],
            "{$prefix}.salario_minimo" => ['required', 'numeric', 'min:0', 'max:200000'],
            "{$prefix}.salario_campo" => ['required', Rule::in(SalarioCampo::values())],
            "{$prefix}.faixa_modo" => ['required', Rule::in(FaixaSalarialModo::values())],
            "{$prefix}.incluir_a_confirmar" => ['required', 'boolean'],
            "{$prefix}.formacoes" => ['required', 'array', 'min:1'],
            "{$prefix}.formacoes.*" => [Rule::in(Formacao::values())],
            "{$prefix}.formacoes_excecoes" => ['nullable', 'array', 'max:20'],
            "{$prefix}.formacoes_excecoes.*" => ['string', 'min:3', 'max:80'],
            "{$prefix}.apenas_ti" => ['required', 'boolean'],
            "{$prefix}.municipios" => ['nullable', 'array', 'max:100'],
            "{$prefix}.municipios.*" => ['integer', 'exists:municipios,ibge_id'],
            "{$prefix}.palavras_chave" => ['nullable', 'array', 'max:20'],
            "{$prefix}.palavras_chave.*" => ['string', 'min:2', 'max:60'],
        ];
    }

    /** @param  array<string, mixed>  $input */
    public static function toCriteria(array $input): FilterCriteria
    {
        return FilterCriteria::fromArray([
            ...$input,
            'salario_minimo_centavos' => (int) round(((float) ($input['salario_minimo'] ?? 0)) * 100),
            'municipios' => $input['municipios'] ?? [],
            'palavras_chave' => array_values(array_filter(array_map('trim', (array) ($input['palavras_chave'] ?? [])))),
            'formacoes_excecoes' => array_values(array_filter(array_map('trim', (array) ($input['formacoes_excecoes'] ?? [])))),
        ]);
    }

    /**
     * Formato do formulário (salário em reais).
     *
     * @return array<string, mixed>
     */
    public static function toForm(FilterCriteria $c): array
    {
        $data = $c->toArray();
        $data['salario_minimo'] = $c->salarioMinimoCentavos / 100;
        unset($data['salario_minimo_centavos']);

        return $data;
    }
}
