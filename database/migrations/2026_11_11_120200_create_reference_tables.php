<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabelas de referência: UFs, municípios (IBGE), bancas e órgãos.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ufs', function (Blueprint $table) {
            $table->char('sigla', 2)->primary();
            $table->string('nome', 60);
            $table->unsignedSmallInteger('ibge_id')->unique();
            $table->string('regiao', 20);
            // UFs monitoradas por padrão (PR, SC, RS, MA). Editável.
            $table->boolean('monitorada')->default(false);
        });

        Schema::create('municipios', function (Blueprint $table) {
            $table->unsignedInteger('ibge_id')->primary();
            $table->char('uf', 2);
            $table->string('nome', 120);
            // minúsculo, sem acento, para matching de texto coletado
            $table->string('nome_normalizado', 120);

            $table->foreign('uf')->references('sigla')->on('ufs');
            $table->index(['uf', 'nome_normalizado']);
        });
        DB::statement('CREATE INDEX municipios_nome_trgm ON municipios USING gin (nome_normalizado gin_trgm_ops)');

        Schema::create('bancas', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('sigla', 40)->nullable();
            $table->string('slug')->unique();
            $table->string('site')->nullable();
            // Termos alternativos usados para reconhecer a banca em textos ("FGV", "Fundação Getulio Vargas")
            $table->jsonb('aliases')->default('[]');
            $table->jsonb('ufs_atuacao')->default('[]');
            $table->boolean('ativa')->default(true);
            $table->text('observacoes')->nullable();
            $table->timestamps();
        });

        Schema::create('orgaos', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('nome_normalizado');
            $table->string('sigla', 40)->nullable();
            $table->string('esfera', 20);
            $table->string('poder', 30)->default('executivo');
            $table->char('uf', 2)->nullable();
            $table->unsignedInteger('municipio_id')->nullable();
            $table->timestamps();

            $table->foreign('uf')->references('sigla')->on('ufs');
            $table->foreign('municipio_id')->references('ibge_id')->on('municipios')->nullOnDelete();
            $table->unique(['nome_normalizado', 'uf', 'esfera']);
        });
        DB::statement('CREATE INDEX orgaos_nome_trgm ON orgaos USING gin (nome_normalizado gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('orgaos');
        Schema::dropIfExists('bancas');
        Schema::dropIfExists('municipios');
        Schema::dropIfExists('ufs');
    }
};
