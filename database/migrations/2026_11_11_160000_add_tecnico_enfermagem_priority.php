<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Técnico em Enfermagem passa a ser área prioritária, no mesmo patamar de TI:
 * - flags por cargo/concurso (preenchidas por `php artisan concursos:reclassify`);
 * - nos critérios gravados (globais e perfis), vira formação aceita em vez de "exceção",
 *   e "apenas_ti" vira "apenas_prioritarios".
 */
return new class extends Migration {
    private const string EXCECAO_ANTIGA = 'tecnico em enfermagem';

    public function up(): void
    {
        Schema::table('cargos', function (Blueprint $table) {
            $table->boolean('is_tec_enfermagem')->default(false)->index();
        });
        Schema::table('concursos', function (Blueprint $table) {
            $table->boolean('has_tec_enfermagem')->default(false);
        });

        $this->rewriteCriteria(function (array $c): array {
            $formacoes = (array) ($c['formacoes'] ?? ['qualquer_area', 'ti']);
            if (! in_array('tecnico_enfermagem', $formacoes, true)) {
                $formacoes[] = 'tecnico_enfermagem';
            }
            $c['formacoes'] = array_values($formacoes);
            $c['formacoes_excecoes'] = array_values(array_filter(
                (array) ($c['formacoes_excecoes'] ?? []),
                fn($e) => self::normalize((string) $e) !== self::EXCECAO_ANTIGA,
            ));
            $c['apenas_prioritarios'] = (bool) ($c['apenas_prioritarios'] ?? $c['apenas_ti'] ?? false);
            unset($c['apenas_ti']);

            return $c;
        });
    }

    public function down(): void
    {
        $this->rewriteCriteria(function (array $c): array {
            $c['formacoes'] = array_values(array_diff((array) ($c['formacoes'] ?? []), ['tecnico_enfermagem']));
            $c['formacoes_excecoes'] = array_values([...(array) ($c['formacoes_excecoes'] ?? []), 'técnico em enfermagem']);
            $c['apenas_ti'] = (bool) ($c['apenas_prioritarios'] ?? false);
            unset($c['apenas_prioritarios']);

            return $c;
        });

        Schema::table('concursos', fn(Blueprint $t) => $t->dropColumn('has_tec_enfermagem'));
        Schema::table('cargos', fn(Blueprint $t) => $t->dropColumn('is_tec_enfermagem'));
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $fn */
    private function rewriteCriteria(callable $fn): void
    {
        foreach (DB::table('filter_profiles')->get(['id', 'criteria']) as $row) {
            $criteria = json_decode((string) $row->criteria, true);
            if (is_array($criteria)) {
                DB::table('filter_profiles')->where('id', $row->id)->update(['criteria' => json_encode($fn($criteria))]);
            }
        }

        $setting = DB::table('settings')->where('key', 'interest_criteria')->first();
        if ($setting !== null) {
            $criteria = json_decode((string) $setting->value, true);
            if (is_array($criteria)) {
                DB::table('settings')->where('key', 'interest_criteria')->update(['value' => json_encode($fn($criteria))]);
            }
            Cache::forget('setting:interest_criteria');
        }
    }

    private static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return strtr($s, ['é' => 'e', 'ê' => 'e', 'á' => 'a', 'ã' => 'a', 'í' => 'i', 'ó' => 'o', 'ç' => 'c']);
    }
};
