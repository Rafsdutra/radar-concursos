<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/** Relatório da avaliação: totais por leitura e uma linha por edital. */
final readonly class EvaluationReport
{
    private const array LABELS = [
        'cargos' => 'Cargos encontrados',
        'precisao' => 'Cargos lidos que existem',
        'nome' => 'Nome igual ao do edital (dos encontrados)',
        'vagas' => 'Vagas',
        'escolaridade' => 'Escolaridade',
        'salario' => 'Salário',
        'jornada' => 'Jornada',
        'numero_edital' => 'Nº do edital',
        'inscricao_inicio' => 'Início das inscrições',
        'inscricao_fim' => 'Fim das inscrições',
        'data_prova' => 'Data da prova',
        'taxa_min' => 'Taxa mínima',
        'taxa_max' => 'Taxa máxima',
    ];

    /** @param  list<EvaluationRow>  $rows */
    public function __construct(public array $rows) {}

    public static function label(string $reading): string
    {
        return match ($reading) {
            EvaluateExtraction::LLM => 'IA',
            default => ucfirst($reading),
        };
    }

    /** @return array<string, Score> leitura => soma de todos os editais */
    public function totals(): array
    {
        $totals = [];
        foreach ($this->rows as $row) {
            foreach ($row->scores as $reading => $score) {
                $totals[$reading] = ($totals[$reading] ?? new Score())->plus($score);
            }
        }

        return $totals;
    }

    /** @return list<string> */
    public function readings(): array
    {
        return array_keys($this->totals());
    }

    /** @return array<string, array<string, string>> métrica => leitura => "93% (41/44)" */
    public function table(): array
    {
        $totals = $this->totals();
        $table = [];
        foreach (self::LABELS as $metric => $label) {
            foreach ($totals as $reading => $score) {
                $table[$label][$reading] = match ($metric) {
                    'cargos' => self::pct($score->recall(), $score->found, $score->expected),
                    'precisao' => self::pct($score->precision(), $score->found, $score->read),
                    default => self::pct($score->accuracy($metric), $score->fields[$metric][0] ?? 0, $score->fields[$metric][1] ?? 0),
                };
            }
        }
        $conflicts = $totals[EvaluateExtraction::RECONCILED]->conflicts ?? null;
        if ($conflicts !== null) {
            $table['Divergências para revisão'] = array_map(static fn() => '', $totals);
            $table['Divergências para revisão'][EvaluateExtraction::RECONCILED] = (string) $conflicts;
        }

        return $table;
    }

    public function toMarkdown(): string
    {
        $readings = $this->readings();
        $lines = ['| | ' . implode(' | ', array_map(self::label(...), $readings)) . ' |', '|---|' . str_repeat('---|', count($readings))];
        foreach ($this->table() as $label => $values) {
            $lines[] = "| {$label} | " . implode(' | ', array_map(static fn(string $r) => $values[$r] ?? '', $readings)) . ' |';
        }

        $lines[] = '';
        $lines[] = '| Edital | ' . implode(' | ', array_map(static fn(string $r) => self::label($r) . ': cargos / salário', $readings)) . ' |';
        $lines[] = '|---|' . str_repeat('---|', count($readings));
        foreach ($this->rows as $row) {
            $cells = array_map(static function (string $r) use ($row): string {
                $s = $row->scores[$r] ?? null;

                return $s === null ? '—' : self::short($s->recall()) . ' / ' . self::short($s->accuracy('salario'));
            }, $readings);
            $lines[] = '| ' . $row->slug . ($row->llmTruncated ? ' ✂️' : '') . ' | ' . implode(' | ', $cells) . ' |';
        }

        return implode("\n", $lines) . "\n";
    }

    private static function pct(?float $ratio, int $right, int $total): string
    {
        return $ratio === null ? '—' : sprintf('%d%% (%d/%d)', (int) round($ratio * 100), $right, $total);
    }

    private static function short(?float $ratio): string
    {
        return $ratio === null ? '—' : ((int) round($ratio * 100)) . '%';
    }
}
