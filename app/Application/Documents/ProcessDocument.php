<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\Exceptions\BlockedByBotProtectionException;
use App\Application\Collection\Exceptions\RobotsDisallowedException;
use App\Application\Collection\ProcessCollectedConcurso;
use App\Application\Contracts\DocumentFetcher;
use App\Application\Contracts\DocumentTextExtractor;
use App\Application\Contracts\EditalParser;
use App\Domain\Enums\DataAuthority;
use App\Domain\Enums\DocumentType;
use App\Domain\Enums\SourceType;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Edital/retificação: baixa o PDF, extrai o texto, lê o quadro de cargos e o cronograma e
 * incorpora ao concurso com autoridade de "edital" (prevalece sobre a notícia do agregador,
 * mas não sobre a revisão manual). Retificação nova (ou edital substituído) gera evento.
 */
final readonly class ProcessDocument
{
    public const string SOURCE_SLUG = 'editais';

    public const int MAX_ATTEMPTS = 3;

    public const int MAX_TEXT_FOR_MATCHING = 20000;

    public function __construct(
        private DocumentFetcher $fetcher,
        private DocumentTextExtractor $text,
        private EditalParser $parser,
        private ProcessCollectedConcurso $processor,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private bool $llmEnabled = false,
    ) {}

    /** @return string processed | unchanged | skipped | failed */
    public function __invoke(Document $doc, bool $force = false): string
    {
        $now = CarbonImmutable::instance($this->clock->now());
        if (! in_array($doc->tipo, [DocumentType::Edital, DocumentType::Retificacao], true)) {
            return $this->finish($doc, 'skipped', 'Tipo de documento não processado.');
        }

        $doc->attempts = (int) $doc->attempts + 1;
        try {
            $fetched = $this->fetcher->fetch($doc->url);
        } catch (RobotsDisallowedException|BlockedByBotProtectionException $e) {
            // Nunca contornamos: o documento fica registrado só com o link.
            return $this->finish($doc, 'skipped', $e->getMessage());
        } catch (Throwable $e) {
            $this->logger->warning('document.fetch.failed', ['document_id' => $doc->id, 'url' => $doc->url, 'error' => $e->getMessage()]);

            return $this->finish($doc, $doc->attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending', $e->getMessage());
        }

        $wasProcessed = $doc->processed_at !== null && $doc->hash !== null;
        $changed = $doc->hash !== $fetched->hash;
        $doc->fill([
            'hash' => $fetched->hash, 'path' => $fetched->path, 'mime' => $fetched->mime,
            'size_bytes' => $fetched->size, 'fetched_at' => $now,
        ]);
        if (! $changed && $wasProcessed && ! $force) {
            return $this->finish($doc, 'processed', null, 'unchanged');
        }

        try {
            $extracted = $this->text->extract($fetched);
        } catch (Throwable $e) {
            return $this->finish($doc, 'failed', 'Falha ao extrair o texto: ' . $e->getMessage());
        }
        $doc->fill(['texto' => $extracted->text, 'extractor' => $extracted->extractor, 'processed_at' => $now]);
        if ($extracted->isEmpty()) {
            // PDF escaneado: as regras não têm o que ler, mas o LLM lê o PDF (imagem das páginas).
            if ($this->queueForLlm($doc, LlmRequest::INPUT_PDF, $fetched->isPdf())) {
                return $this->finish($doc, 'failed', 'Documento sem texto extraível (PDF escaneado?); enviado para a leitura do PDF pela IA.');
            }

            return $this->finish($doc, 'failed', 'Documento sem texto extraível (PDF escaneado?).');
        }

        $concurso = $doc->concurso_id === null ? null : Concurso::query()->with(['orgao', 'municipio'])->find($doc->concurso_id);
        if ($concurso !== null) {
            $data = $this->parser->parse($extracted->text, $now->startOfDay());
            $this->incorporate($doc, $concurso, $data, $fetched, $extracted, retificacao: $doc->tipo === DocumentType::Retificacao || ($wasProcessed && $changed));

            if ($data->gaps() !== []) {
                // Quadro de cargos não lido: o PDF preserva a tabela melhor que o texto extraído.
                $cargosGap = in_array(EditalData::GAP_CARGOS, $data->gaps(), true);
                $this->queueForLlm($doc, $cargosGap && $fetched->isPdf() ? LlmRequest::INPUT_PDF : LlmRequest::INPUT_TEXT, true);
            }
        }

        return $this->finish($doc, 'processed', null);
    }

    /**
     * Põe o edital na fila do LLM (o lote sai pelo `llm:submit`). Só editais de um concurso conhecido;
     * documento já enviado não volta para a fila.
     */
    private function queueForLlm(Document $doc, string $input, bool $eligible): bool
    {
        if (! $this->llmEnabled || ! $eligible || $doc->tipo !== DocumentType::Edital || $doc->concurso_id === null
            || in_array($doc->llm_status, ['queued', 'submitted', 'done'], true)) {
            return false;
        }
        $doc->llm_status = 'queued';
        $doc->llm_input = $input;

        return true;
    }

    private function incorporate(Document $doc, Concurso $concurso, EditalData $data, FetchedDocument $fetched, ExtractedText $text, bool $retificacao): void
    {
        $raw = new RawConcurso(
            url: $doc->url,
            titulo: $concurso->titulo,
            orgaoNome: $concurso->orgao->nome,
            uf: $concurso->uf,
            municipioNome: $concurso->municipio?->nome,
            esfera: $concurso->esfera,
            numeroEdital: $data->numeroEdital,
            inscricaoInicio: $data->inscricaoInicio,
            inscricaoFim: $data->inscricaoFim,
            dataProva: $data->dataProva,
            taxaMin: $data->taxaMin,
            taxaMax: $data->taxaMax,
            escolaridades: $data->escolaridades,
            // Retificação costuma trazer só trechos do quadro: os cargos vêm do edital de abertura.
            cargos: $doc->tipo === DocumentType::Edital ? $data->cargos : [],
            texto: mb_substr($text->text, 0, self::MAX_TEXT_FOR_MATCHING),
            confianca: $data->confianca(),
            retificacao: $retificacao,
            rawHash: $fetched->hash,
            rawPath: $fetched->path,
        );

        $this->processor->process($raw, self::source(), authority: DataAuthority::Edital, target: $concurso);
        $this->logger->info('document.processed', [
            'document_id' => $doc->id, 'concurso_id' => $concurso->id,
            'cargos' => count($data->cargos), 'gaps' => $data->gaps(), 'extractor' => $text->extractor,
        ]);
    }

    private function finish(Document $doc, string $status, ?string $error, ?string $result = null): string
    {
        $doc->status = $status;
        $doc->error = $error !== null ? mb_substr($error, 0, 1000) : null;
        $doc->save();

        return $result ?? $status;
    }

    /** Fonte interna que registra a procedência "edital" (sem coleta própria). */
    public static function source(): Source
    {
        return Source::query()->firstOrCreate(['slug' => self::SOURCE_SLUG], [
            'nome' => 'Editais (PDF)',
            'tipo' => SourceType::Documento,
            'adapter_class' => '',
            'base_url' => null,
            'config' => [],
            'prioridade' => 90,
            'frequencia_minutos' => 0,
            'ativa' => false,
            'disabled_reason' => 'Fonte interna: documentos baixados a partir dos links das outras fontes.',
        ]);
    }
}
