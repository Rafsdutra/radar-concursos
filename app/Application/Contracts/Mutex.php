<?php

declare(strict_types=1);

namespace App\Application\Contracts;

/** Porta: exclusão mútua entre processos/workers. */
interface Mutex
{
    /**
     * Executa o callback segurando a trava; devolve null sem executar se ela já estiver ocupada.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    public function tryRun(string $key, int $ttlSeconds, callable $callback): mixed;
}
