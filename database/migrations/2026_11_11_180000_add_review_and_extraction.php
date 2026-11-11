<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5:
 * - field_authority: quem definiu cada campo (1 = fonte, 2 = edital, 3 = revisão manual).
 *   Uma fonte de autoridade menor não sobrescreve o que veio de uma maior.
 * - revisão manual (quem/quando) e sugestões de extração (LLM) para a fila de revisão;
 * - documentos: tentativas e erro da extração.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('concursos', function (Blueprint $table) {
            $table->jsonb('field_authority')->default('{}');
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('cargos', function (Blueprint $table) {
            $table->jsonb('field_authority')->default('{}');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | processed | failed | skipped
        });

        Schema::create('extraction_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concurso_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 30);
            $table->string('model', 80)->nullable();
            $table->jsonb('payload');
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->string('status', 20)->default('pending'); // pending | applied | rejected
            $table->timestamps();

            $table->index(['concurso_id', 'status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extraction_suggestions');
        Schema::table('documents', fn(Blueprint $t) => $t->dropColumn(['attempts', 'error', 'status']));
        Schema::table('cargos', fn(Blueprint $t) => $t->dropColumn('field_authority'));
        Schema::table('concursos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['field_authority', 'reviewed_at']);
        });
    }
};
