<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 (alertas): a entrega guarda a mensagem (para o resumo diário e para o push adiado
 * pelo horário de silêncio) e quando pode sair. Eventos anteriores à ativação dos alertas
 * são marcados como despachados, para não disparar notificações retroativas.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->jsonb('payload')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->index(['status', 'available_at']);
        });

        DB::table('concurso_events')->whereNull('dispatched_at')->update(['dispatched_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->dropIndex(['status', 'available_at']);
            $table->dropColumn(['payload', 'available_at']);
        });
    }
};
