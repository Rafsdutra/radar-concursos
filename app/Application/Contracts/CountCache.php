<?php

declare(strict_types=1);

namespace App\Application\Contracts;

/**
 * Porta: cache das contagens caras (abas da listagem, números do início).
 *
 * As chaves embutem uma "versão" por escopo: `bump('concursos')` (dados de concursos mudaram) ou
 * `bump('user:{id}')` (favoritos/descartes do usuário mudaram) invalida tudo o que dependia dela,
 * sem precisar conhecer as chaves. O TTL curto é a rede de segurança.
 */
interface CountCache
{
    public const string CONCURSOS = 'concursos';

    /**
     * @template T
     *
     * @param  list<string>  $scopes  escopos de versão de que o valor depende
     * @param  callable(): T  $compute
     * @return T
     */
    public function remember(string $key, array $scopes, callable $compute): mixed;

    public function bump(string $scope): void;
}
