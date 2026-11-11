<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Extensões e configuração de busca textual em português sem acentos.
 *
 * - unaccent + pg_trgm: busca e similaridade (dedup de concursos/órgãos).
 * - f_unaccent(): wrapper IMMUTABLE de unaccent(), necessário para usar em índices e
 *   colunas geradas (unaccent() é apenas STABLE).
 * - pt_unaccent: configuração de FTS = portuguese + unaccent antes do stemming.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION f_unaccent(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $func$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $func$
        SQL);

        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_ts_config WHERE cfgname = 'pt_unaccent') THEN
                    CREATE TEXT SEARCH CONFIGURATION pt_unaccent (COPY = portuguese);
                    ALTER TEXT SEARCH CONFIGURATION pt_unaccent
                        ALTER MAPPING FOR hword, hword_part, word
                        WITH unaccent, portuguese_stem;
                END IF;
            END
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TEXT SEARCH CONFIGURATION IF EXISTS pt_unaccent');
        DB::statement('DROP FUNCTION IF EXISTS f_unaccent(text)');
        // As extensões ficam: podem ser usadas por outros objetos do banco.
    }
};
