<?php

declare(strict_types=1);

namespace App\Application\Concursos;

/** Resposta da IA sobre os nomes em dúvida de um concurso. */
final readonly class CargoNameVerdict
{
    /** @param  list<string>  $naoSaoCargos  nomes, como enviados, que a IA disse não serem cargo */
    public function __construct(
        public array $naoSaoCargos,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
