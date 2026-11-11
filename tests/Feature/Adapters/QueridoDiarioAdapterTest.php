<?php

declare(strict_types=1);

use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Adapters\QueridoDiarioAdapter;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'api.queridodiario.org.br/robots.txt' => Http::response('User-agent: *' . "\n" . 'Allow: /'),
        'api.queridodiario.org.br/gazettes*' => Http::response(fixtureContents('json/querido_diario_gazettes.json'), 200, ['Content-Type' => 'application/json']),
    ]);

    $this->source = makeSource(QueridoDiarioAdapter::class, ['base_url' => 'https://api.queridodiario.org.br']);
    $this->adapter = app(QueridoDiarioAdapter::class, ['source' => $this->source, 'config' => [
        'ufs' => ['PR', 'MA'], 'termos' => ['concurso público'], 'dias_retroativos' => 3,
    ]]);
});

it('lista diários das UFs monitoradas e registra a cobertura', function () {
    $items = iterator_to_array($this->adapter->fetchListing(), false);

    expect($items)->toHaveCount(3) // SP fica de fora
        ->and($this->adapter->coverage())->toBe(['PR' => ['4119905', '4106902'], 'MA' => ['2111300']]);

    Http::assertSent(fn($r) => str_contains($r->url(), 'querystring=%22concurso%20p%C3%BAblico%22')
        && str_contains($r->url(), 'published_since='));
});

it('transforma edital de abertura em concurso de baixa confiança', function () {
    $items = collect(iterator_to_array($this->adapter->fetchListing(), false));
    $raw = $this->adapter->fetchDetail($items->first(fn($i) => $i->meta['territory_name'] === 'Ponta Grossa'));

    expect($raw->orgaoNome)->toBe('Prefeitura de Ponta Grossa')
        ->and($raw->esfera)->toBe(Esfera::Municipal)
        ->and($raw->numeroEdital)->toBe('05/2026')
        ->and($raw->inscricaoInicio?->toDateString())->toBe('2026-11-16')
        ->and($raw->inscricaoFim?->toDateString())->toBe('2026-12-15')
        ->and($raw->dataProva?->toDateString())->toBe('2027-02-01')
        ->and($raw->confianca)->toBe(0.4)
        ->and($raw->cargos[0]->nome)->toBe('Analista de Sistemas');
});

it('ignora convocações e outras publicações que não são abertura', function () {
    $items = collect(iterator_to_array($this->adapter->fetchListing(), false));

    $this->adapter->fetchDetail($items->first(fn($i) => $i->meta['territory_name'] === 'Curitiba'));
})->throws(SkipItemException::class);

it('identifica processo seletivo', function () {
    $items = collect(iterator_to_array($this->adapter->fetchListing(), false));
    $raw = $this->adapter->fetchDetail($items->first(fn($i) => $i->uf === 'MA'));

    expect($raw->tipo)->toBe('processo_seletivo')
        ->and($raw->titulo)->toBe('Processo seletivo — São Luís/MA');
});

it('reporta saúde ruim quando a API está fora do ar', function () {
    Http::swap(new Factory());
    Http::fake(['api.queridodiario.org.br/*' => Http::response('no available server', 503)]);
    $adapter = app(QueridoDiarioAdapter::class, ['source' => $this->source, 'config' => []]);

    expect($adapter->health()->ok)->toBeFalse();
});
