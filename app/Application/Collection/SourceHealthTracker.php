<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Domain\Enums\SourceRunStatus;
use App\Models\Source;
use App\Models\SourceRun;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Saúde da fonte: status final da execução, contadores de sucesso/falha, média de itens
 * (para detectar "0 itens" anômalo), desativação por robots.txt/anti-bot e cobertura.
 */
final class SourceHealthTracker
{
    private const int MIN_ITEMS_FOR_ANOMALY = 5;

    public function finalStatus(SourceRun $run, ?Throwable $fatal, Source $source): SourceRunStatus
    {
        if ($fatal !== null) {
            return $run->items_read > 0 && $run->items_read > $run->errors_count ? SourceRunStatus::Partial : SourceRunStatus::Failed;
        }
        // 0 itens quando a fonte costuma trazer vários: provavelmente o layout mudou.
        if ($run->items_read === 0 && ($source->avg_items ?? 0) >= self::MIN_ITEMS_FOR_ANOMALY) {
            return SourceRunStatus::Failed;
        }
        if ($run->errors_count === 0) {
            return SourceRunStatus::Success;
        }

        return $run->errors_count < $run->items_read ? SourceRunStatus::Partial : SourceRunStatus::Failed;
    }

    public function update(Source $source, SourceRun $run, ?string $error, ?string $disableReason, CarbonImmutable $now): void
    {
        $source->last_run_at = $now;

        if ($run->status === SourceRunStatus::Success || $run->status === SourceRunStatus::Partial) {
            $source->last_success_at = $now;
            $source->consecutive_failures = 0;
            $source->avg_items = $source->avg_items === null
                ? $run->items_read
                : (int) round(($source->avg_items * 3 + $run->items_read) / 4);
            $source->last_error = $run->status === SourceRunStatus::Partial ? $error : null;
        } else {
            $source->last_failure_at = $now;
            $source->consecutive_failures++;
            $source->last_error = $error ?? ($run->items_read === 0 ? 'Nenhum item encontrado (o layout da fonte pode ter mudado)' : 'Falha');
        }

        if ($disableReason !== null) {
            $source->ativa = false;
            $source->disabled_reason = $disableReason;
        }

        $source->save();
    }

    /** @param  array<string, list<string>>  $coverage  UF → municípios (IBGE) vistos nesta coleta */
    public function addCoverage(Source $source, array $coverage): void
    {
        $config = $source->config;
        $current = (array) ($config['cobertura'] ?? []);
        foreach ($coverage as $uf => $ids) {
            $current[$uf] = array_values(array_unique([...(array) ($current[$uf] ?? []), ...$ids]));
        }
        $config['cobertura'] = $current;
        $source->config = $config;
        $source->save();
    }
}
