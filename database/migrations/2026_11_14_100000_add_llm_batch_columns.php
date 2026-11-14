<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extração via LLM em lote (Message Batches, metade do preço):
 * - documents: fila do LLM (queued → submitted → done | failed), lote e entrada (texto ou PDF);
 * - extraction_suggestions: o que foi aplicado sozinho (sem conflito com a leitura por regras)
 *   e as divergências que ficam para a revisão humana.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('llm_status', 20)->nullable()->index(); // queued | submitted | done | failed
            $table->string('llm_input', 10)->nullable();           // text | pdf
            $table->string('llm_batch_id', 100)->nullable()->index();
            $table->timestamp('llm_submitted_at')->nullable();
        });

        Schema::table('extraction_suggestions', function (Blueprint $table) {
            $table->boolean('auto_applied')->default(false);
            $table->jsonb('conflicts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('extraction_suggestions', fn(Blueprint $t) => $t->dropColumn(['auto_applied', 'conflicts']));
        Schema::table('documents', fn(Blueprint $t) => $t->dropColumn(['llm_status', 'llm_input', 'llm_batch_id', 'llm_submitted_at']));
    }
};
