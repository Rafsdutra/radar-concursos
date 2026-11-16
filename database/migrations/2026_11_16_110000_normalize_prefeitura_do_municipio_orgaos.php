<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Prefeitura do Município de X" passa a ter o nome canônico "prefeitura de X"
 * (OrgaoClassifier::canonical). Onde as duas formas já existem, os concursos passam para o
 * órgão "prefeitura de X" e o outro é apagado (índice único em nome_normalizado + uf + esfera).
 */
return new class extends Migration {
    private const string PATTERN = '^prefeitura de municipio (de|do|da) ';

    public function up(): void
    {
        $newKey = "regexp_replace(m.nome_normalizado, '" . self::PATTERN . "', 'prefeitura de ')";
        $pairs = 'select m.id as old_id, p.id as new_id from orgaos m join orgaos p'
            . " on p.nome_normalizado = {$newKey} and p.uf is not distinct from m.uf and p.esfera = m.esfera"
            . " where m.nome_normalizado ~ '" . self::PATTERN . "'";

        DB::transaction(function () use ($newKey, $pairs): void {
            DB::update("update concursos c set orgao_id = x.new_id from ({$pairs}) x where c.orgao_id = x.old_id");
            DB::delete("delete from orgaos where id in (select old_id from ({$pairs}) x)");
            DB::update("update orgaos m set nome_normalizado = {$newKey} where m.nome_normalizado ~ '" . self::PATTERN . "'");
        });
    }

    public function down(): void
    {
        // Irreversível.
    }
};
