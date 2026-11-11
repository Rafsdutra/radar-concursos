<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\Formacao;
use App\Domain\Enums\SalarioCampo;
use App\Domain\Filtering\FilterCriteria;
use Illuminate\Validation\Rule;

/**
 * Validação e conversão do bloco "criteria" (perfis de filtro e critérios globais).
 * O salário mínimo chega em reais do formulário e vira centavos no domínio.
 */
trait ValidatesFilterCriteria
{
    /** @return array<string, mixed> */
    protected function criteriaRules(): array
    {
        return [
            'criteria' => ['required', 'array'],
            'criteria.ufs' => ['required', 'array', 'min:1'],
            'criteria.ufs.*' => ['string', 'size:2', 'exists:ufs,sigla'],
            'criteria.escolaridades' => ['required', 'array', 'min:1'],
            'criteria.escolaridades.*' => [Rule::in(Escolaridade::values())],
            'criteria.esferas' => ['required', 'array', 'min:1'],
            'criteria.esferas.*' => [Rule::in(Esfera::values())],
            'criteria.salario_minimo' => ['required', 'numeric', 'min:0', 'max:200000'],
            'criteria.salario_campo' => ['required', Rule::in(SalarioCampo::values())],
            'criteria.faixa_modo' => ['required', Rule::in(FaixaSalarialModo::values())],
            'criteria.incluir_a_confirmar' => ['required', 'boolean'],
            'criteria.formacoes' => ['required', 'array', 'min:1'],
            'criteria.formacoes.*' => [Rule::in(Formacao::values())],
            'criteria.formacoes_excecoes' => ['nullable', 'array', 'max:20'],
            'criteria.formacoes_excecoes.*' => ['string', 'min:3', 'max:80'],
            'criteria.apenas_prioritarios' => ['required', 'boolean'],
            'criteria.municipios' => ['nullable', 'array', 'max:100'],
            'criteria.municipios.*' => ['integer', 'exists:municipios,ibge_id'],
            'criteria.palavras_chave' => ['nullable', 'array', 'max:20'],
            'criteria.palavras_chave.*' => ['string', 'min:2', 'max:60'],
        ];
    }

    public function criteria(): FilterCriteria
    {
        /** @var array<string, mixed> $input */
        $input = $this->validated('criteria');

        return FilterCriteria::fromArray([
            ...$input,
            'salario_minimo_centavos' => (int) round(((float) ($input['salario_minimo'] ?? 0)) * 100),
            'municipios' => $input['municipios'] ?? [],
            'palavras_chave' => self::cleanList($input['palavras_chave'] ?? []),
            'formacoes_excecoes' => self::cleanList($input['formacoes_excecoes'] ?? []),
        ]);
    }

    /** @return list<string> */
    private static function cleanList(mixed $values): array
    {
        return array_values(array_filter(array_map(static fn($v) => trim((string) $v), (array) $values), static fn(string $v) => $v !== ''));
    }
}
