<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Município de X" passa a ter o mesmo nome canônico de "Prefeitura de X"
 * (OrgaoClassifier::canonical), para a deduplicação achar o mesmo concurso entre fontes.
 * Onde as duas formas já existem, os concursos passam para o órgão "prefeitura de" e o
 * outro é apagado (índice único em nome_normalizado + uf + esfera).
 */
return new class extends Migration {
    private const string NEW_KEY = "regexp_replace(m.nome_normalizado, '^municipio (de|do|da) ', 'prefeitura de ')";

    public function up(): void
    {
        DB::transaction(function (): void {
            $pairs = 'select m.id as old_id, p.id as new_id from orgaos m join orgaos p'
                . ' on p.nome_normalizado = ' . self::NEW_KEY . ' and p.uf is not distinct from m.uf and p.esfera = m.esfera'
                . " where m.nome_normalizado ~ '^municipio (de|do|da) '";

            DB::update("update concursos c set orgao_id = x.new_id from ({$pairs}) x where c.orgao_id = x.old_id");
            DB::delete("delete from orgaos where id in (select old_id from ({$pairs}) x)");
            DB::update('update orgaos m set nome_normalizado = ' . self::NEW_KEY . " where m.nome_normalizado ~ '^municipio (de|do|da) '");
        });
    }

    public function down(): void
    {
        // Irreversível: não há como saber quais eram "município de".
    }
};
