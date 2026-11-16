<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

use App\Domain\Concursos\Authority\AuthorityStamps;

/** O que a fusão de listas precisa saber de um cargo. */
final readonly class CargoRef
{
    /**
     * @param  string  $key  nome normalizado (identidade do cargo dentro do concurso)
     * @param  array<string, mixed>  $fillable  campos simples que o outro lado pode completar
     */
    public function __construct(
        public string $key,
        public AuthorityStamps $stamps,
        public array $fillable = [],
        public bool $cadastroReserva = false,
    ) {}
}
