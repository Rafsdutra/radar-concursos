<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Enums\SourceType;
use App\Models\Source;
use Illuminate\Database\Seeder;

/**
 * Fontes iniciais (data/sources.json).
 *
 * Campos "de código" (adapter, tipo, URL base) são sempre atualizados; campos que o admin
 * controla pelo painel (ativa, frequência, config) só são definidos na criação.
 * Fontes só nascem ativas se o adapter existe e o robots.txt/termos foram verificados
 * (registro em "verificacao").
 */
class SourceSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{slug: string, nome: string, tipo: string, adapter_class: string, base_url: string|null, prioridade: int, ativa?: bool, disabled_reason?: string, verificacao?: string, config: array<string, mixed>}> $sources */
        $sources = json_decode((string) file_get_contents(database_path('seeders/data/sources.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($sources as $s) {
            $tipo = SourceType::from($s['tipo']);
            $implemented = class_exists($s['adapter_class']);

            $source = Source::query()->where('slug', $s['slug'])->first();
            if ($source !== null) {
                $source->fill([
                    'nome' => $s['nome'],
                    'tipo' => $tipo,
                    'adapter_class' => $s['adapter_class'],
                    'base_url' => $s['base_url'],
                ])->save();

                continue;
            }

            $ativa = ($s['ativa'] ?? false) && $implemented;
            $source = new Source([
                'slug' => $s['slug'],
                'nome' => $s['nome'],
                'tipo' => $tipo,
                'adapter_class' => $s['adapter_class'],
                'base_url' => $s['base_url'],
                'config' => $s['config'],
                'prioridade' => $s['prioridade'],
                'frequencia_minutos' => $tipo->defaultFrequencyMinutes(),
                'ativa' => $ativa,
                'disabled_reason' => $ativa ? null : ($s['disabled_reason'] ?? ($implemented ? 'Aguardando verificação de robots.txt/termos de uso' : 'Adapter ainda não implementado')),
            ]);
            if (isset($s['verificacao'])) {
                $source->robots_checked_at = now();
            }
            $source->save();
        }
    }
}
