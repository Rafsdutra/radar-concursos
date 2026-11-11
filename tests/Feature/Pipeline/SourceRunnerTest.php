<?php

declare(strict_types=1);

use App\Application\Collection\RunSource;
use App\Domain\Enums\SourceRunStatus;
use App\Infrastructure\Sources\Adapters\Aggregators\ConcursosNoBrasilAdapter;
use App\Infrastructure\Sources\Adapters\Aggregators\PciConcursosAdapter;
use App\Models\Concurso;
use App\Models\Source;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedReferenceData();
    Storage::fake('local');
    Http::preventStrayRequests();
    $this->runner = app(RunSource::class);
});

function fakeCnb(): void
{
    Http::fake([
        'concursosnobrasil.com/robots.txt' => Http::response(fixtureContents('robots/cnb.txt')),
        'concursosnobrasil.com/concursos/pr/' => Http::response(fixtureContents('html/cnb_listing_pr.html')),
        'concursosnobrasil.com/concursos/pr/2026/10/21/concurso-prefeitura-de-quedas-do-iguacu*' => Http::response(fixtureContents('html/cnb_detail_quedas.html')),
        'concursosnobrasil.com/concursos/pr/2026/07/14/concurso-detran*' => Http::response(fixtureContents('html/cnb_detail_detran_previsto.html')),
        // Demais matérias: página quebrada → erro no item, coleta continua
        'concursosnobrasil.com/*' => Http::response('erro', 500),
    ]);
}

function cnbSource(): Source
{
    return makeSource(ConcursosNoBrasilAdapter::class, [
        'slug' => 'concursos-no-brasil', 'base_url' => 'https://concursosnobrasil.com', 'config' => ['ufs' => ['PR']],
    ]);
}

it('processa a fonte item a item, registrando erros sem parar a coleta', function () {
    fakeCnb();
    $source = cnbSource();

    $run = $this->runner->run($source, 'manual');

    expect($run->status)->toBe(SourceRunStatus::Partial)
        ->and($run->items_read)->toBe(19)
        ->and($run->items_new)->toBe(2)
        ->and($run->errors_count)->toBe(17)
        ->and($run->errors[0]['url'])->toStartWith('https://concursosnobrasil.com/')
        ->and(Concurso::query()->count())->toBe(2)
        ->and($source->fresh()->last_success_at)->not->toBeNull();
});

it('pula o detalhe quando a listagem não mudou (backfill retomável)', function () {
    fakeCnb();
    $source = cnbSource();
    $this->runner->run($source);

    $second = $this->runner->run($source);

    expect($second->items_skipped)->toBe(2)
        ->and($second->items_new)->toBe(0)
        ->and(Concurso::query()->count())->toBe(2);
});

it('isola uma fonte quebrada e registra o erro na fonte', function () {
    Http::fake(['www.pciconcursos.com.br/*' => Http::response('erro', 500)]);
    $broken = makeSource(PciConcursosAdapter::class, ['slug' => 'pci', 'base_url' => 'https://www.pciconcursos.com.br', 'config' => ['ufs' => ['PR']]]);

    $run = $this->runner->run($broken);
    $broken->refresh();

    expect($run->status)->toBe(SourceRunStatus::Failed)
        ->and($broken->consecutive_failures)->toBe(1)
        ->and($broken->last_error)->toContain('HTTP 500')
        ->and($broken->ativa)->toBeTrue();
});

it('desativa a fonte quando o robots.txt proíbe a coleta', function () {
    Http::fake(['www.pciconcursos.com.br/robots.txt' => Http::response("User-agent: *\nDisallow: /concursos/\n")]);
    $source = makeSource(PciConcursosAdapter::class, ['slug' => 'pci', 'base_url' => 'https://www.pciconcursos.com.br', 'config' => ['ufs' => ['PR']]]);

    $run = $this->runner->run($source);
    $source->refresh();

    expect($run->status)->toBe(SourceRunStatus::Failed)
        ->and($source->ativa)->toBeFalse()
        ->and($source->disabled_reason)->toContain('robots.txt');
    Http::assertNotSent(fn($r) => str_contains($r->url(), '/concursos/sul/'));
});

it('desativa a fonte protegida por desafio anti-bot, sem tentar contornar', function () {
    Http::fake([
        'www.pciconcursos.com.br/robots.txt' => Http::response("User-agent: *\nAllow: /\n"),
        'www.pciconcursos.com.br/*' => Http::response('<html><head><title>Just a moment...</title></head><script src="https://challenges.cloudflare.com/x.js"></script></html>', 403),
    ]);
    $source = makeSource(PciConcursosAdapter::class, ['slug' => 'pci', 'base_url' => 'https://www.pciconcursos.com.br', 'config' => ['ufs' => ['PR']]]);

    $this->runner->run($source);

    expect($source->fresh()->ativa)->toBeFalse()
        ->and($source->fresh()->disabled_reason)->toContain('anti-bot');
});

it('sinaliza 0 itens como anomalia quando a fonte costuma trazer vários', function () {
    Http::fake([
        'concursosnobrasil.com/robots.txt' => Http::response(fixtureContents('robots/cnb.txt')),
        'concursosnobrasil.com/*' => Http::response('<html><main id="conteudo"><p>layout novo</p></main></html>'),
    ]);
    $source = cnbSource();
    $source->forceFill(['avg_items' => 20])->save();

    $run = $this->runner->run($source);

    expect($run->status)->toBe(SourceRunStatus::Failed)
        ->and($source->fresh()->last_error)->toContain('layout');
});

it('o comando de backfill roda só as fontes ativas e mostra o resumo', function () {
    fakeCnb();
    cnbSource();
    makeSource(PciConcursosAdapter::class, ['slug' => 'pci-inativa', 'ativa' => false, 'disabled_reason' => 'teste']);

    $this->artisan('concursos:backfill', ['--uf' => ['PR']])
        ->expectsOutputToContain('Coletando')
        ->assertSuccessful();

    expect(Concurso::query()->count())->toBe(2);
    Http::assertNotSent(fn($r) => str_contains($r->url(), 'pciconcursos'));
});

it('continua com as outras UFs quando uma página de listagem falha', function () {
    Http::fake([
        'concursosnobrasil.com/robots.txt' => Http::response(fixtureContents('robots/cnb.txt')),
        'concursosnobrasil.com/concursos/ma/' => Http::response('erro', 500),
        'concursosnobrasil.com/concursos/pr/' => Http::response(fixtureContents('html/cnb_listing_pr.html')),
        'concursosnobrasil.com/*' => Http::response('erro', 500),
    ]);
    $source = makeSource(ConcursosNoBrasilAdapter::class, [
        'slug' => 'concursos-no-brasil', 'base_url' => 'https://concursosnobrasil.com', 'config' => ['ufs' => ['MA', 'PR']],
    ]);

    $run = $this->runner->run($source);

    expect($run->items_read)->toBe(19)
        ->and(collect($run->errors)->pluck('url'))->toContain('https://concursosnobrasil.com/concursos/ma/');
});

it('não roda a mesma fonte duas vezes ao mesmo tempo', function () {
    $source = cnbSource();
    $lock = Cache::lock("source-run:{$source->id}", 60);
    $lock->get();

    $run = $this->runner->run($source);
    $lock->release();

    expect($run->status)->toBe(SourceRunStatus::Skipped);
    Http::assertNothingSent();
});
