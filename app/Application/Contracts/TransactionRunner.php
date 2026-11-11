<?php

declare(strict_types=1);

namespace App\Application\Contracts;

/** Porta: unidade de trabalho transacional, opcionalmente serializada por uma chave. */
interface TransactionRunner
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  string|null  $lockKey  execuções com a mesma chave não correm em paralelo
     * @return T
     */
    public function run(callable $callback, ?string $lockKey = null): mixed;
}
