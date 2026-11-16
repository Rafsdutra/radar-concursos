<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

/** Mesmo cargo dos dois lados: qual registro fica e o que ele recebe do outro. */
final readonly class CargoResolution
{
    /** @param  array<string, mixed>  $fill  campos vazios do vencedor, completados pelo perdedor */
    public function __construct(
        public string $key,
        public bool $theirsWins,
        public array $fill,
        public bool $cadastroReserva,
    ) {}
}
