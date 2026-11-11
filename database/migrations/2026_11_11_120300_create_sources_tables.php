<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fontes de coleta e o log de cada execução.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('nome');
            $table->string('tipo', 30)->index();
            // FQCN da implementação de SourceAdapter
            $table->string('adapter_class');
            $table->string('base_url')->nullable();
            $table->foreignId('banca_id')->nullable()->constrained('bancas')->nullOnDelete();
            // Configuração específica do adapter (UFs, URLs por estado, termos de busca...)
            $table->jsonb('config')->default('{}');
            $table->boolean('ativa')->default(false)->index();
            $table->unsignedInteger('frequencia_minutos')->default(180);
            $table->unsignedSmallInteger('prioridade')->default(100);
            // Motivo de desativação (ex.: robots.txt proíbe, termos de uso, layout quebrado)
            $table->string('disabled_reason')->nullable();
            $table->timestamp('robots_checked_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            // Média móvel de itens por execução, usada para detectar "0 itens" anômalo
            $table->unsignedInteger('avg_items')->nullable();
            $table->timestamp('health_alerted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('source_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->string('trigger', 20)->default('schedule'); // schedule | manual | backfill
            $table->string('status', 20)->index();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('items_read')->default(0);
            $table->unsignedInteger('items_new')->default(0);
            $table->unsignedInteger('items_updated')->default(0);
            $table->unsignedInteger('items_skipped')->default(0);
            $table->unsignedInteger('errors_count')->default(0);
            // Lista de erros resumidos [{message, url, at}] — sem dados sensíveis
            $table->jsonb('errors')->default('[]');
            // Cursor para retomar um backfill interrompido
            $table->jsonb('cursor')->nullable();
            $table->timestamps();

            $table->index(['source_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_runs');
        Schema::dropIfExists('sources');
    }
};
