<?php

declare(strict_types=1);

use App\Domain\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default(UserRole::User->value)->index();
            $table->string('timezone', 64)->default('America/Sao_Paulo');
            // Horário de silêncio do push (null = sem silêncio). Pode cruzar a meia-noite.
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->time('digest_time')->default('07:00');
            // Lembretes de prazo de inscrição, em dias antes do fim (ex.: [7, 3, 1]).
            $table->jsonb('deadline_reminder_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role', 'timezone', 'quiet_hours_start', 'quiet_hours_end',
                'digest_time', 'deadline_reminder_days',
            ]);
        });
    }
};
