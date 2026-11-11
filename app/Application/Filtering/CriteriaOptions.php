<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Contracts\Geography;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\Formacao;
use App\Domain\Enums\SalarioCampo;

/** Opções do formulário de critérios (perfis do usuário e critérios globais). */
final readonly class CriteriaOptions
{
    public function __construct(private Geography $geography) {}

    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        return [
            'ufs' => $this->geography->ufs(),
            'escolaridades' => Escolaridade::options(),
            'esferas' => Esfera::options(),
            'salario_campos' => SalarioCampo::options(),
            'faixa_modos' => FaixaSalarialModo::options(),
            'formacoes' => Formacao::options(),
        ];
    }
}
