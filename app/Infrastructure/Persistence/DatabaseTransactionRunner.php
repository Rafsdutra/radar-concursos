<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\TransactionRunner;
use Illuminate\Database\ConnectionInterface;

/**
 * Transação do banco; a chave opcional vira um advisory lock do PostgreSQL válido
 * até o fim da transação (serializa, entre workers, o processamento do mesmo órgão).
 */
final readonly class DatabaseTransactionRunner implements TransactionRunner
{
    public function __construct(private ConnectionInterface $db) {}

    public function run(callable $callback, ?string $lockKey = null): mixed
    {
        return $this->db->transaction(function () use ($callback, $lockKey) {
            if ($lockKey !== null) {
                $this->db->select('select pg_advisory_xact_lock(?)', [crc32($lockKey)]);
            }

            return $callback();
        });
    }
}
