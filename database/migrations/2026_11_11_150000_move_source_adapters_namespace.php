<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Refatoração para Clean Architecture: os adapters de coleta saíram de App\Sources\Adapters
 * para App\Infrastructure\Sources\Adapters. A coluna sources.adapter_class guarda o FQCN,
 * então os registros existentes precisam acompanhar a mudança.
 */
return new class extends Migration {
    private const string OLD = 'App\\Sources\\Adapters\\';

    private const string NEW = 'App\\Infrastructure\\Sources\\Adapters\\';

    public function up(): void
    {
        DB::update('update sources set adapter_class = replace(adapter_class, ?, ?) where adapter_class like ?', [
            self::OLD, self::NEW, str_replace('\\', '\\\\', self::OLD) . '%',
        ]);
    }

    public function down(): void
    {
        DB::update('update sources set adapter_class = replace(adapter_class, ?, ?) where adapter_class like ?', [
            self::NEW, self::OLD, str_replace('\\', '\\\\', self::NEW) . '%',
        ]);
    }
};
