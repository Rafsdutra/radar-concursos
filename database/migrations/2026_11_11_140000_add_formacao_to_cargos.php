<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formação exigida por cargo (qualquer área / TI / específica) e generalização da aba
 * "salário desconhecido" para "a confirmar" (salário OU formação não identificados).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cargos', function (Blueprint $table) {
            // Calculada pelo classificador (nome do cargo + declarada pela fonte)
            $table->string('formacao', 20)->nullable()->index();
            // Informada pela fonte (ex.: "graduação em qualquer área"); tem precedência sobre a inferência
            $table->string('formacao_declarada', 20)->nullable();
        });

        Schema::table('concursos', function (Blueprint $table) {
            $table->renameColumn('has_salario_desconhecido', 'has_a_confirmar');
        });
    }

    public function down(): void
    {
        Schema::table('concursos', function (Blueprint $table) {
            $table->renameColumn('has_a_confirmar', 'has_salario_desconhecido');
        });
        Schema::table('cargos', fn(Blueprint $t) => $t->dropColumn(['formacao', 'formacao_declarada']));
    }
};
