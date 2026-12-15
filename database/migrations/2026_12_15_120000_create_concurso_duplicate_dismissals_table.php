<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('concurso_duplicate_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concurso_a_id')->constrained('concursos')->cascadeOnDelete();
            $table->foreignId('concurso_b_id')->constrained('concursos')->cascadeOnDelete();
            $table->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['concurso_a_id', 'concurso_b_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('concurso_duplicate_dismissals');
    }
};
