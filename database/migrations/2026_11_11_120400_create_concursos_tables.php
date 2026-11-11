<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Núcleo do domínio: concursos, cargos, fontes por concurso, versões, eventos e documentos.
 * Valores monetários sempre em centavos (int).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('concursos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos');
            $table->foreignId('banca_id')->nullable()->constrained('bancas')->nullOnDelete();
            $table->char('uf', 2)->nullable();
            $table->unsignedInteger('municipio_id')->nullable();
            $table->string('esfera', 20);
            $table->string('poder', 30)->default('executivo');
            $table->string('status', 30)->default('previsto');

            $table->string('titulo');
            $table->text('resumo')->nullable();
            $table->string('numero_edital', 60)->nullable();
            $table->unsignedSmallInteger('ano')->nullable();

            $table->string('url_edital', 2048)->nullable();
            $table->string('url_inscricao', 2048)->nullable();
            $table->string('url_pagina', 2048)->nullable();

            $table->date('inscricao_inicio')->nullable();
            $table->date('inscricao_fim')->nullable();
            $table->date('data_prova')->nullable();
            $table->unsignedInteger('taxa_min_centavos')->nullable();
            $table->unsignedInteger('taxa_max_centavos')->nullable();

            // Agregados derivados dos cargos (para ordenar/filtrar sem join)
            $table->unsignedInteger('vagas_total')->nullable();
            $table->unsignedInteger('salario_max_centavos')->nullable();
            $table->boolean('has_ti')->default(false);
            $table->boolean('matches_filter')->default(false);
            $table->boolean('has_salario_desconhecido')->default(false);

            // Deduplicação: órgão normalizado + UF + ano + nº do edital
            $table->string('fingerprint', 64)->index();
            // Texto agregado (órgão, cargos, município, banca) que alimenta a busca
            $table->text('search_text')->default('');

            // Qualidade da extração (0..1) e fila de revisão manual
            $table->decimal('confianca', 3, 2)->default(1);
            $table->boolean('needs_review')->default(false);
            $table->jsonb('review_reasons')->default('[]');

            $table->timestamp('first_seen_at');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->foreign('uf')->references('sigla')->on('ufs');
            $table->foreign('municipio_id')->references('ibge_id')->on('municipios')->nullOnDelete();
            $table->index(['uf', 'status']);
            $table->index('status');
            $table->index('inscricao_fim');
            $table->index('data_prova');
            $table->index('first_seen_at');
            $table->index(['matches_filter', 'first_seen_at']);
            $table->index('needs_review');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE concursos
            ADD COLUMN search tsvector
            GENERATED ALWAYS AS (to_tsvector('pt_unaccent'::regconfig, coalesce(search_text, ''))) STORED
        SQL);
        DB::statement('CREATE INDEX concursos_search_gin ON concursos USING gin (search)');
        DB::statement('CREATE INDEX concursos_titulo_trgm ON concursos USING gin (f_unaccent(lower(titulo)) gin_trgm_ops)');

        Schema::create('cargos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concurso_id')->constrained()->cascadeOnDelete();
            $table->string('nome');
            $table->string('nome_normalizado');
            $table->string('area', 60)->nullable();
            $table->boolean('is_ti')->default(false);
            $table->string('escolaridade', 20)->nullable();
            $table->unsignedInteger('vagas')->nullable();
            $table->boolean('cadastro_reserva')->default(false);
            $table->unsignedInteger('salario_base')->nullable();       // centavos
            $table->unsignedInteger('remuneracao_total')->nullable();  // centavos
            $table->unsignedInteger('salario_min')->nullable();        // centavos (faixa)
            $table->unsignedInteger('salario_max')->nullable();        // centavos (faixa)
            $table->boolean('salario_desconhecido')->default(false);
            $table->string('salario_texto')->nullable();               // texto original
            $table->string('jornada', 40)->nullable();
            $table->string('lotacao')->nullable();
            // Passou nos critérios globais de interesse (listagem padrão)
            $table->boolean('matches_filter')->default(false);
            $table->decimal('confianca', 3, 2)->default(1);
            $table->timestamps();

            $table->unique(['concurso_id', 'nome_normalizado']);
            $table->index(['matches_filter', 'is_ti']);
            $table->index('escolaridade');
        });
        DB::statement('CREATE INDEX cargos_nome_trgm ON cargos USING gin (nome_normalizado gin_trgm_ops)');

        Schema::create('concurso_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concurso_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->string('external_id')->nullable();
            $table->string('url', 2048);
            $table->string('title')->nullable();
            // Hash do conteúdo bruto + caminho no storage (auditoria/reprocessamento)
            $table->string('raw_hash', 64)->nullable();
            $table->string('raw_path')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['source_id', 'url']);
            $table->index('concurso_id');
        });

        Schema::create('concurso_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concurso_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->jsonb('snapshot');
            $table->string('hash', 64);
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at');

            $table->unique(['concurso_id', 'version']);
        });

        Schema::create('concurso_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concurso_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->jsonb('payload')->default('{}');
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('occurred_at');
            // Quando o dispatcher de notificações processou este evento
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();

            $table->index(['concurso_id', 'occurred_at']);
            $table->index(['type', 'occurred_at']);
            $table->index('dispatched_at');
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concurso_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('tipo', 30)->default('edital');
            $table->string('titulo')->nullable();
            $table->string('url', 2048);
            $table->string('hash', 64)->nullable();
            $table->string('path')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->longText('texto')->nullable();
            $table->string('extractor', 30)->nullable(); // pdftotext | pdfparser | html | llm
            $table->date('published_at')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['concurso_id', 'url']);
            $table->index('hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('concurso_events');
        Schema::dropIfExists('concurso_versions');
        Schema::dropIfExists('concurso_sources');
        Schema::dropIfExists('cargos');
        Schema::dropIfExists('concursos');
    }
};
