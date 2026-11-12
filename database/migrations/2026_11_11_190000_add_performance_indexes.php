<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 (performance): índices das consultas quentes.
 * - FKs de concursos (o Postgres não indexa FK sozinho): dedup por órgão, filtros por banca/município;
 * - user_concurso por concurso (público dos alertas);
 * - calendário (início das inscrições);
 * - contagem de não lidas do sininho (roda em toda página): índice parcial;
 * - ordenação padrão da listagem (áreas prioritárias primeiro, depois as mais recentes).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('concursos', function (Blueprint $table) {
            $table->index('orgao_id');
            $table->index('banca_id');
            $table->index('municipio_id');
            $table->index('inscricao_inicio');
        });
        Schema::table('user_concurso', fn(Blueprint $t) => $t->index('concurso_id'));

        DB::statement('create index notifications_unread_idx on notifications (notifiable_id, notifiable_type) where read_at is null');
        DB::statement('create index notifications_notifiable_created_idx on notifications (notifiable_id, notifiable_type, created_at desc)');
        DB::statement('create index concursos_prioritarios_recentes_idx on concursos (((has_ti or has_tec_enfermagem)) desc, first_seen_at desc)');
    }

    public function down(): void
    {
        DB::statement('drop index if exists concursos_prioritarios_recentes_idx');
        DB::statement('drop index if exists notifications_notifiable_created_idx');
        DB::statement('drop index if exists notifications_unread_idx');
        Schema::table('user_concurso', fn(Blueprint $t) => $t->dropIndex(['concurso_id']));
        Schema::table('concursos', function (Blueprint $table) {
            $table->dropIndex(['orgao_id']);
            $table->dropIndex(['banca_id']);
            $table->dropIndex(['municipio_id']);
            $table->dropIndex(['inscricao_inicio']);
        });
    }
};
