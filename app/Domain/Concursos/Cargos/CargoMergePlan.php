<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

/** Resultado da fusão de duas listas de cargos, pronto para ser aplicado na persistência. */
final readonly class CargoMergePlan
{
    /**
     * @param  list<string>  $deleteOurs  cargos do registro que fica que saem
     * @param  list<string>  $dropTheirs  cargos do duplicado que são descartados
     * @param  list<string>  $moveTheirs  cargos do duplicado que passam como estão
     * @param  list<CargoResolution>  $resolved  cargos presentes dos dois lados
     */
    public function __construct(
        public array $deleteOurs,
        public array $dropTheirs,
        public array $moveTheirs,
        public array $resolved,
    ) {}
}
