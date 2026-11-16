<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Application\Contracts\EditalParser;
use App\Application\Contracts\EvaluationDataset;
use App\Application\Contracts\ReconciliationSandbox;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Caso de uso: mede a leitura de editais contra o gabarito, em três versões — regras, IA e o
 * resultado conciliado (o que o usuário vê). Usa a resposta guardada da IA: não chama a API.
 */
final readonly class EvaluateExtraction
{
    public const string RULES = 'regras';

    public const string LLM = 'ia';

    public const string RECONCILED = 'conciliado';

    public function __construct(
        private EvaluationDataset $dataset,
        private EditalParser $parser,
        private ReconciliationSandbox $sandbox,
        private ClockInterface $clock,
    ) {}

    public function __invoke(?string $only = null): EvaluationReport
    {
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $rows = [];
        foreach ($this->dataset->cases($only) as $case) {
            if ($case->expected === null) {
                continue;
            }
            $rules = $this->parser->parse($case->text, $today);
            $scores = [self::RULES => ExtractionScorer::score($case->expected, Reading::fromRules($rules), $case->slug)];
            if ($case->llmPayload !== null) {
                $scores[self::LLM] = ExtractionScorer::score($case->expected, Reading::fromLlm($case->llmPayload), $case->slug);
                $scores[self::RECONCILED] = ExtractionScorer::score($case->expected, $this->sandbox->reconcile($rules, $case->llmPayload, $case->text), $case->slug);
            }
            $rows[] = new EvaluationRow($case->slug, $case->llmTruncated(), $scores);
        }

        return new EvaluationReport($rows);
    }
}
