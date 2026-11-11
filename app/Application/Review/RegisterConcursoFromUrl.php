<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawDocument;
use App\Application\Collection\Exceptions\SourceException;
use App\Application\Collection\ProcessCollectedConcurso;
use App\Application\Contracts\DocumentFetcher;
use App\Application\Contracts\DocumentTextExtractor;
use App\Application\Contracts\EditalParser;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Enums\DataAuthority;
use App\Domain\Enums\DocumentType;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\SourceType;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Cadastro manual pela URL do edital (PDF) ou da página do concurso: baixa (respeitando
 * robots.txt), extrai e passa pelo mesmo pipeline das fontes (dedup, classificação, eventos).
 */
final readonly class RegisterConcursoFromUrl
{
    public const string SOURCE_SLUG = 'manual';

    public function __construct(
        private DocumentFetcher $fetcher,
        private DocumentTextExtractor $text,
        private EditalParser $parser,
        private ProcessCollectedConcurso $processor,
        private ClockInterface $clock,
    ) {}

    public function __invoke(string $url, string $orgaoNome, string $uf, ?string $municipio = null, ?string $titulo = null, ?Esfera $esfera = null): Concurso
    {
        try {
            $fetched = $this->fetcher->fetch($url);
            $extracted = $this->text->extract($fetched);
        } catch (SourceException $e) {
            throw new BusinessRuleViolation('Não foi possível baixar o endereço: ' . $e->getMessage(), previous: $e);
        }
        if ($extracted->isEmpty()) {
            throw new BusinessRuleViolation('O documento não tem texto extraível (PDF escaneado?). Cadastre os dados pela revisão.');
        }

        $now = CarbonImmutable::instance($this->clock->now());
        $data = $this->parser->parse($extracted->text, $now->startOfDay());
        $isPdf = $fetched->isPdf();

        $result = $this->processor->process(new RawConcurso(
            url: $url,
            titulo: $titulo ?? "Concurso {$orgaoNome}",
            orgaoNome: $orgaoNome,
            uf: mb_strtoupper($uf),
            municipioNome: $municipio,
            esfera: $esfera,
            numeroEdital: $data->numeroEdital,
            urlEdital: $isPdf ? $url : null,
            inscricaoInicio: $data->inscricaoInicio,
            inscricaoFim: $data->inscricaoFim,
            dataProva: $data->dataProva,
            taxaMin: $data->taxaMin,
            taxaMax: $data->taxaMax,
            escolaridades: $data->escolaridades,
            cargos: $data->cargos,
            documents: $isPdf ? [] : [new RawDocument($url, DocumentType::Outro, 'Página do concurso')],
            texto: mb_substr($extracted->text, 0, 20000),
            confianca: $data->confianca(),
            rawHash: $fetched->hash,
            rawPath: $fetched->path,
        ), self::source(), authority: DataAuthority::Edital);

        // O edital já foi lido aqui: não precisa entrar na fila de documentos.
        if ($isPdf) {
            Document::query()->where('concurso_id', $result->concurso->id)->where('url', $url)->update([
                'hash' => $fetched->hash, 'path' => $fetched->path, 'mime' => $fetched->mime, 'size_bytes' => $fetched->size,
                'texto' => $extracted->text, 'extractor' => $extracted->extractor,
                'fetched_at' => $now, 'processed_at' => $now, 'status' => 'processed',
            ]);
        }

        return $result->concurso;
    }

    public static function source(): Source
    {
        return Source::query()->firstOrCreate(['slug' => self::SOURCE_SLUG], [
            'nome' => 'Cadastro manual',
            'tipo' => SourceType::Manual,
            'adapter_class' => '',
            'base_url' => null,
            'config' => [],
            'prioridade' => 0,
            'frequencia_minutos' => 0,
            'ativa' => false,
            'disabled_reason' => 'Cadastro manual pela URL do edital (Admin → Revisão).',
        ]);
    }
}
