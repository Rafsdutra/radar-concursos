<?php

declare(strict_types=1);

namespace App\Infrastructure\Evaluation;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\ProcessCollectedConcurso;
use App\Application\Contracts\ReconciliationSandbox;
use App\Application\Documents\EditalData;
use App\Application\Documents\ProcessDocument;
use App\Application\Documents\RecordLlmExtraction;
use App\Application\Evaluation\Reading;
use App\Domain\Enums\DataAuthority;
use App\Domain\Enums\DocumentType;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\SalaryInfo;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use Illuminate\Support\Facades\DB;

/**
 * Roda o caminho de produção numa transação que é sempre desfeita: cria um concurso, incorpora
 * a leitura das regras com autoridade de edital (como o ProcessDocument) e concilia a resposta
 * da IA (RecordLlmExtraction::reapply). Lê o resultado e não deixa nada no banco.
 */
final readonly class DatabaseReconciliationSandbox implements ReconciliationSandbox
{
    public function __construct(
        private ProcessCollectedConcurso $processor,
        private RecordLlmExtraction $llm,
    ) {}

    public function reconcile(EditalData $rules, array $llmPayload, string $text): Reading
    {
        DB::beginTransaction();
        try {
            $raw = new RawConcurso(
                url: 'eval://edital',
                titulo: 'Avaliação da leitura de editais',
                orgaoNome: 'Sandbox da avaliação de leitura de editais',
                esfera: Esfera::Municipal,
                numeroEdital: $rules->numeroEdital,
                inscricaoInicio: $rules->inscricaoInicio,
                inscricaoFim: $rules->inscricaoFim,
                dataProva: $rules->dataProva,
                taxaMin: $rules->taxaMin,
                taxaMax: $rules->taxaMax,
                escolaridades: $rules->escolaridades,
                cargos: $rules->cargos,
                confianca: $rules->confianca(),
            );
            $concurso = $this->processor->process($raw, ProcessDocument::source(), authority: DataAuthority::Edital)->concurso;

            $doc = Document::query()->create([
                'concurso_id' => $concurso->id, 'tipo' => DocumentType::Edital, 'url' => 'eval://edital', 'texto' => $text,
            ]);
            $suggestion = ExtractionSuggestion::query()->create([
                'concurso_id' => $concurso->id, 'document_id' => $doc->id, 'provider' => 'eval', 'model' => 'eval',
                'payload' => $llmPayload, 'status' => 'pending',
            ]);
            $suggestion = $this->llm->reapply($suggestion);

            $concurso = Concurso::query()->with('cargos')->findOrFail($concurso->id);

            return new Reading(
                cargos: array_values($concurso->cargos->map(static fn(Cargo $c) => new RawCargo(
                    nome: $c->nome,
                    vagas: $c->vagas,
                    cadastroReserva: (bool) $c->cadastro_reserva,
                    escolaridade: $c->escolaridade,
                    salario: $c->salario_estimado ? null : new SalaryInfo(base: $c->salario_base, total: $c->remuneracao_total),
                    jornada: $c->jornada,
                ))->all()),
                numeroEdital: $concurso->numero_edital,
                inscricaoInicio: $concurso->inscricao_inicio?->toImmutable(),
                inscricaoFim: $concurso->inscricao_fim?->toImmutable(),
                dataProva: $concurso->data_prova?->toImmutable(),
                taxaMin: $concurso->taxa_min_centavos,
                taxaMax: $concurso->taxa_max_centavos,
                conflicts: count((array) ($suggestion->conflicts ?? [])),
            );
        } finally {
            DB::rollBack();
        }
    }
}
