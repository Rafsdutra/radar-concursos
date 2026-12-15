<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verificação dos nomes de cargo pela IA (ReviewCargoNames): os nomes que ela recusou (a coleta não os
 * traz de volta) e a assinatura da lista já verificada (só volta para a IA quando a lista muda).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('concursos', function (Blueprint $table): void {
            $table->jsonb('cargos_rejeitados')->default('[]');
            $table->string('cargos_verificados_hash', 64)->nullable();
            $table->timestamp('cargos_verificados_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('concursos', function (Blueprint $table): void {
            $table->dropColumn(['cargos_rejeitados', 'cargos_verificados_hash', 'cargos_verificados_em']);
        });
    }
};
