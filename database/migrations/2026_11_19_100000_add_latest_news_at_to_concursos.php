<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data de publicação da notícia mais recente já incorporada ao concurso (NewsOrder). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('concursos', function (Blueprint $table): void {
            $table->timestamp('latest_news_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('concursos', function (Blueprint $table): void {
            $table->dropColumn('latest_news_at');
        });
    }
};
