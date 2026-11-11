<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfis de filtro, acompanhamento pessoal, preferências e entregas de notificação,
 * além de configurações globais (critérios de interesse da listagem padrão).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->jsonb('value');
            $table->timestamps();
        });

        Schema::create('filter_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nome');
            // Ver App\Domain\Filtering\FilterCriteria para o formato
            $table->jsonb('criteria');
            $table->boolean('is_default')->default(false);
            $table->boolean('notify')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'is_default']);
        });

        Schema::create('user_concurso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('concurso_id')->constrained()->cascadeOnDelete();
            $table->boolean('favorito')->default(false);
            $table->string('status_pessoal', 20)->nullable();
            $table->text('anotacoes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'concurso_id']);
            $table->index(['user_id', 'favorito']);
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('notification_type', 40);
            $table->string('channel', 20);
            $table->boolean('enabled')->default(true);
            $table->string('frequency', 20)->default('imediato');
            $table->timestamps();

            $table->unique(['user_id', 'notification_type', 'channel']);
        });

        // Idempotência: um evento nunca é entregue duas vezes no mesmo canal ao mesmo usuário.
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('concurso_event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('notification_type', 40);
            $table->string('channel', 20);
            // sha256(user|tipo|referência|canal) — referência = evento, lembrete (concurso+dias) etc.
            $table->string('idempotency_key', 64)->unique();
            $table->string('status', 20)->default('pending'); // pending | queued_digest | sent | failed
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'channel', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('user_concurso');
        Schema::dropIfExists('filter_profiles');
        Schema::dropIfExists('settings');
    }
};
