<?php

declare(strict_types=1);

namespace App\Domain\Filtering;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\Formacao;
use App\Domain\Enums\SalarioCampo;
use JsonSerializable;

/**
 * Critérios de interesse aplicados por cargo.
 * Usado tanto nos critérios globais (settings) quanto nos perfis de filtro dos usuários.
 */
final readonly class FilterCriteria implements JsonSerializable
{
    public const array DEFAULT_EXCECOES = [];

    /**
     * @param  list<string>  $ufs  siglas
     * @param  list<Escolaridade>  $escolaridades  níveis aceitos (técnico conta como médio)
     * @param  list<Esfera>  $esferas
     * @param  list<int>  $municipios  códigos IBGE (vazio = todos)
     * @param  list<string>  $palavrasChave  termos que o cargo deve conter (vazio = qualquer)
     * @param  list<Formacao>  $formacoes  formações exigidas aceitas (padrão: qualquer área + TI + técnico em enfermagem)
     * @param  list<string>  $formacoesExcecoes  cargos de formação específica aceitos mesmo assim (ex.: "técnico em radiologia")
     */
    public function __construct(
        public array $ufs = ['PR', 'SC', 'RS', 'MA'],
        public array $escolaridades = [Escolaridade::Medio, Escolaridade::Superior],
        public int $salarioMinimoCentavos = 400_000,
        public SalarioCampo $salarioCampo = SalarioCampo::RemuneracaoTotal,
        public FaixaSalarialModo $faixaModo = FaixaSalarialModo::Maximo,
        public bool $incluirAConfirmar = true,
        /** Só cargos das áreas prioritárias (TI e Técnico em Enfermagem). */
        public bool $apenasPrioritarios = false,
        public array $esferas = [Esfera::Municipal, Esfera::Estadual, Esfera::Federal],
        public array $municipios = [],
        public array $palavrasChave = [],
        public array $formacoes = [Formacao::QualquerArea, Formacao::Ti, Formacao::TecnicoEnfermagem],
        public array $formacoesExcecoes = self::DEFAULT_EXCECOES,
    ) {}

    public static function defaults(): self
    {
        return new self();
    }

    public function aceitaFormacao(Formacao $f): bool
    {
        return in_array($f, $this->formacoes, true);
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $d = self::defaults();

        return new self(
            ufs: array_values(array_map('strval', (array) ($data['ufs'] ?? $d->ufs))),
            escolaridades: array_values(array_filter(array_map(
                static fn($v) => $v instanceof Escolaridade ? $v : Escolaridade::tryFrom((string) $v),
                (array) ($data['escolaridades'] ?? $d->escolaridades),
            ))),
            salarioMinimoCentavos: (int) ($data['salario_minimo_centavos'] ?? $d->salarioMinimoCentavos),
            salarioCampo: SalarioCampo::tryFrom((string) ($data['salario_campo'] ?? '')) ?? $d->salarioCampo,
            faixaModo: FaixaSalarialModo::tryFrom((string) ($data['faixa_modo'] ?? '')) ?? $d->faixaModo,
            // "incluir_salario_desconhecido" era o nome antigo (antes de a aba cobrir também a formação)
            incluirAConfirmar: (bool) ($data['incluir_a_confirmar'] ?? $data['incluir_salario_desconhecido'] ?? $d->incluirAConfirmar),
            // "apenas_ti" era o nome antigo (antes de Técnico em Enfermagem virar área prioritária)
            apenasPrioritarios: (bool) ($data['apenas_prioritarios'] ?? $data['apenas_ti'] ?? $d->apenasPrioritarios),
            esferas: array_values(array_filter(array_map(
                static fn($v) => $v instanceof Esfera ? $v : Esfera::tryFrom((string) $v),
                (array) ($data['esferas'] ?? $d->esferas),
            ))),
            municipios: array_values(array_map('intval', (array) ($data['municipios'] ?? []))),
            palavrasChave: array_values(array_map('strval', (array) ($data['palavras_chave'] ?? []))),
            formacoes: array_values(array_filter(array_map(
                static fn($v) => $v instanceof Formacao ? $v : Formacao::tryFrom((string) $v),
                (array) ($data['formacoes'] ?? $d->formacoes),
            ))),
            formacoesExcecoes: array_values(array_map('strval', (array) ($data['formacoes_excecoes'] ?? $d->formacoesExcecoes))),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'ufs' => $this->ufs,
            'escolaridades' => array_map(static fn(Escolaridade $e) => $e->value, $this->escolaridades),
            'salario_minimo_centavos' => $this->salarioMinimoCentavos,
            'salario_campo' => $this->salarioCampo->value,
            'faixa_modo' => $this->faixaModo->value,
            'incluir_a_confirmar' => $this->incluirAConfirmar,
            'apenas_prioritarios' => $this->apenasPrioritarios,
            'esferas' => array_map(static fn(Esfera $e) => $e->value, $this->esferas),
            'municipios' => $this->municipios,
            'palavras_chave' => $this->palavrasChave,
            'formacoes' => array_map(static fn(Formacao $f) => $f->value, $this->formacoes),
            'formacoes_excecoes' => $this->formacoesExcecoes,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
