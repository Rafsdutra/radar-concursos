<?php

declare(strict_types=1);

use App\Application\Contracts\DocumentTextExtractor;
use App\Application\Contracts\JobScheduler;
use App\Application\Documents\ExtractedText;
use App\Application\Documents\FetchedDocument;
use App\Application\Documents\ProcessDocument;
use App\Application\Documents\ProcessPendingDocuments;
use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\DocumentType;
use App\Domain\Enums\Escolaridade;
use App\Infrastructure\Documents\DocumentTextReader;
use App\Infrastructure\Sources\Http\RawStore;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\Document;
use App\Models\Orgao;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    $this->seed([UfSeeder::class, SettingsSeeder::class]);

    $orgao = Orgao::factory()->create(['nome' => 'Prefeitura Municipal de Ivoti', 'uf' => 'RS']);
    $this->concurso = Concurso::factory()->for($orgao)->create(['uf' => 'RS', 'inscricao_inicio' => null, 'inscricao_fim' => null]);
    Cargo::factory()->for($this->concurso)->create(['nome' => 'Vários cargos', 'escolaridade' => null, 'salario_base' => null, 'remuneracao_total' => null]);

    // Texto real de um edital (pdftotext -layout), servido como se viesse do PDF.
    $this->app->instance(DocumentTextExtractor::class, new class implements DocumentTextExtractor {
        public function extract(FetchedDocument $document): ExtractedText
        {
            return new ExtractedText(fixtureContents('editais/ivoti_abertura.txt'), 'pdftotext');
        }
    });
    $this->jobs = Mockery::spy(JobScheduler::class);
    $this->app->instance(JobScheduler::class, $this->jobs);
});

function pdfDoc(Concurso $c, DocumentType $tipo = DocumentType::Edital, string $url = 'https://editais.test/abertura.pdf'): Document
{
    return Document::query()->create(['concurso_id' => $c->id, 'tipo' => $tipo, 'url' => $url]);
}

function fakePdf(string $body = '%PDF-1.4 edital'): void
{
    Http::fake([
        'editais.test/robots.txt' => Http::response('', 404),
        'editais.test/*' => Http::response($body, 200, ['Content-Type' => 'application/pdf']),
    ]);
}

it('baixa o edital, lê o quadro de cargos e o cronograma e incorpora ao concurso', function () {
    fakePdf();
    $doc = pdfDoc($this->concurso);

    expect(app(ProcessDocument::class)($doc))->toBe('processed');

    $c = $this->concurso->fresh(['cargos']);
    $doc->refresh();
    expect($doc->status)->toBe('processed')
        ->and($doc->extractor)->toBe('pdftotext')
        ->and($doc->hash)->not->toBeNull()
        ->and($c->cargos)->toHaveCount(31) // o cargo genérico sai
        ->and($c->cargos->firstWhere('nome', 'Fiscal Sanitário')->escolaridade)->toBe(Escolaridade::Superior)
        ->and($c->inscricao_fim?->toDateString())->toBe('2026-10-15')
        ->and($c->data_prova?->toDateString())->toBe('2026-11-22')
        ->and($c->numero_edital)->toBe('01/2026')
        ->and($c->field_authority['inscricao_fim'] ?? null)->toBe(2);

    // Não aparece como "nova fonte" na linha do tempo.
    expect(ConcursoEvent::query()->where('type', ConcursoEventType::NovaFonte->value)->count())->toBe(0);
});

it('não reprocessa um edital que não mudou e gera retificação quando ele é substituído', function () {
    $version = 'v1';
    Http::fake(function (Illuminate\Http\Client\Request $r) use (&$version) {
        return str_ends_with($r->url(), '/robots.txt')
            ? Http::response('', 404)
            : Http::response("%PDF-1.4 edital {$version}", 200, ['Content-Type' => 'application/pdf']);
    });
    $doc = pdfDoc($this->concurso);
    app(ProcessDocument::class)($doc);

    expect(app(ProcessDocument::class)($doc->fresh()))->toBe('unchanged');

    $version = 'v2'; // o site substituiu o PDF
    expect(app(ProcessDocument::class)($doc->fresh()))->toBe('processed')
        ->and(ConcursoEvent::query()->where('concurso_id', $this->concurso->id)->where('type', ConcursoEventType::Retificacao->value)->count())->toBe(1);
});

it('a fonte de menor autoridade não sobrescreve o que veio do edital', function () {
    fakePdf();
    app(ProcessDocument::class)(pdfDoc($this->concurso));

    // Agregador informa outro fim de inscrições depois: o do edital prevalece.
    $raw = new App\Application\Collection\DTO\RawConcurso(
        url: 'https://agregador.test/ivoti',
        titulo: $this->concurso->titulo,
        orgaoNome: 'Prefeitura Municipal de Ivoti',
        uf: 'RS',
        inscricaoFim: Carbon\CarbonImmutable::parse('2026-10-30'),
    );
    app(App\Application\Collection\ProcessCollectedConcurso::class)->process($raw, makeSource('X'), target: $this->concurso);

    expect($this->concurso->fresh()->inscricao_fim?->toDateString())->toBe('2026-10-15');
});

it('respeita o robots.txt: documento proibido fica só com o link', function () {
    Http::fake(['editais.test/robots.txt' => Http::response("User-agent: *\nDisallow: /\n")]);
    $doc = pdfDoc($this->concurso);

    expect(app(ProcessDocument::class)($doc))->toBe('skipped')
        ->and($doc->fresh()->error)->toContain('robots.txt');
});

it('processa a fila de pendentes e ignora tipos que não são edital', function () {
    fakePdf();
    pdfDoc($this->concurso);
    pdfDoc($this->concurso, DocumentType::Resultado, 'https://editais.test/resultado.pdf');

    expect(app(ProcessPendingDocuments::class)())->toBe(['processed' => 1]);
});

it('extrai o texto de um PDF real com pdftotext', function () {
    $bytes = fixtureContents('editais/trensurb_aviso.pdf');
    ['hash' => $hash, 'path' => $path] = app(RawStore::class)->put('https://editais.test/aviso.pdf', $bytes, 'application/pdf');

    $text = app(DocumentTextReader::class)->extract(new FetchedDocument('https://editais.test/aviso.pdf', $hash, $path, 'application/pdf', strlen($bytes)));

    expect($text->extractor)->toBe('pdftotext')
        ->and($text->text)->toContain('TRENSURB')
        ->and($text->text)->toContain('19/04/2027');
});

it('IA ligada: PDF escaneado e quadro de cargos não lido entram na fila do lote como PDF', function () {
    config(['radar.llm.enabled' => true]);
    fakePdf();

    // Edital com quadro lido, mas com lacunas (salário/escolaridade de alguns cargos): vai o texto.
    $lido = pdfDoc($this->concurso);
    app(ProcessDocument::class)($lido);
    expect($lido->fresh()->llm_status)->toBeIn(['queued', null]);

    // PDF escaneado (sem texto): vai o PDF.
    $this->app->instance(DocumentTextExtractor::class, new class implements DocumentTextExtractor {
        public function extract(FetchedDocument $document): ExtractedText
        {
            return new ExtractedText('', 'pdftotext');
        }
    });
    $scan = pdfDoc($this->concurso, url: 'https://editais.test/escaneado.pdf');
    app(ProcessDocument::class)($scan);
    $scan->refresh();
    expect($scan->status)->toBe('failed')
        ->and($scan->llm_status)->toBe('queued')
        ->and($scan->llm_input)->toBe('pdf')
        ->and($scan->error)->toContain('IA');

    config(['radar.llm.enabled' => false]);
    $off = pdfDoc($this->concurso, url: 'https://editais.test/outro.pdf');
    app(ProcessDocument::class)($off);
    expect($off->fresh()->llm_status)->toBeNull();
});
