<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colunas usadas pelo pipeline de coleta (Fase 2).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('concursos', function (Blueprint $table) {
            // concurso_publico | processo_seletivo
            $table->string('tipo', 30)->default('concurso_publico')->index();
            // Faixa salarial informada para o concurso como um todo (sem detalhar por cargo)
            $table->unsignedInteger('salario_faixa_min')->nullable();
            $table->unsignedInteger('salario_faixa_max')->nullable();
        });

        Schema::table('cargos', function (Blueprint $table) {
            // match | unknown_salary | no_match (resultado do filtro global)
            $table->string('filter_status', 20)->default('no_match')->index();
            // salario_min/max vieram da faixa do concurso, não do cargo
            $table->boolean('salario_estimado')->default(false);
        });

        Schema::table('concurso_sources', function (Blueprint $table) {
            // Hash dos dados da listagem: se não mudou, o detalhe não é baixado de novo
            $table->string('listing_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('concurso_sources', fn(Blueprint $t) => $t->dropColumn('listing_hash'));
        Schema::table('cargos', fn(Blueprint $t) => $t->dropColumn(['filter_status', 'salario_estimado']));
        Schema::table('concursos', fn(Blueprint $t) => $t->dropColumn(['tipo', 'salario_faixa_min', 'salario_faixa_max']));
    }
};
