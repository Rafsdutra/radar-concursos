<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/** Acertos de uma leitura contra o gabarito; soma-se entre editais (média sobre itens, não sobre editais). */
final readonly class Score
{
    public const array CARGO_FIELDS = ['nome', 'vagas', 'escolaridade', 'salario', 'jornada'];

    public const array EDITAL_FIELDS = ['numero_edital', 'inscricao_inicio', 'inscricao_fim', 'data_prova', 'taxa_min', 'taxa_max'];

    /**
     * @param  int  $expected  cargos no gabarito
     * @param  int  $found  cargos do gabarito que a leitura encontrou
     * @param  int  $read  cargos que a leitura trouxe (os que sobram são falsos positivos)
     * @param  array<string, array{0: int, 1: int}>  $fields  campo => [certos, avaliados]
     * @param  list<string>  $misses  exemplos de erro, para conferir
     */
    public function __construct(
        public int $expected = 0,
        public int $found = 0,
        public int $read = 0,
        public array $fields = [],
        public int $conflicts = 0,
        public array $misses = [],
    ) {}

    public function plus(self $other): self
    {
        $fields = $this->fields;
        foreach ($other->fields as $field => [$right, $total]) {
            $fields[$field] = [($fields[$field][0] ?? 0) + $right, ($fields[$field][1] ?? 0) + $total];
        }

        return new self(
            $this->expected + $other->expected,
            $this->found + $other->found,
            $this->read + $other->read,
            $fields,
            $this->conflicts + $other->conflicts,
            [...$this->misses, ...$other->misses],
        );
    }

    /** Cargos do gabarito encontrados (cobertura). */
    public function recall(): ?float
    {
        return $this->expected === 0 ? null : $this->found / $this->expected;
    }

    /** Cargos lidos que existem no gabarito (o resto é cargo inventado ou mal recortado). */
    public function precision(): ?float
    {
        return $this->read === 0 ? null : $this->found / $this->read;
    }

    public function accuracy(string $field): ?float
    {
        [$right, $total] = $this->fields[$field] ?? [0, 0];

        return $total === 0 ? null : $right / $total;
    }
}
