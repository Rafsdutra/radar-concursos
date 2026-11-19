<?php

declare(strict_types=1);

use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Adapters\DiariosEstaduais\DiarioOficialRsAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'doe-backend.pro.rs.gov.br/robots.txt' => Http::response('[]', 500),
        'doe-backend.pro.rs.gov.br/public/materias/?*' => Http::response(fixtureContents('json/doe_rs_materias.json'), 200, ['Content-Type' => 'application/json']),
        'doe-backend.pro.rs.gov.br/public/materias/1502749' => Http::response(fixtureContents('json/doe_rs_materia_abertura.json'), 200, ['Content-Type' => 'application/json']),
        'doe-backend.pro.rs.gov.br/public/materias/1502840' => Http::response(fixtureContents('json/doe_rs_materia_retificacao.json'), 200, ['Content-Type' => 'application/json']),
    ]);
    $this->travelTo('2026-11-09 07:30:00');

    $source = makeSource(DiarioOficialRsAdapter::class, ['base_url' => 'https://www.diariooficial.rs.gov.br']);
    $this->adapter = app(DiarioOficialRsAdapter::class, ['source' => $source, 'config' => ['termos' => ['concurso'], 'dias_retroativos' => 2]]);
});

it('busca por termo e período e só abre os tipos de matéria em que saem editais', function () {
    $items = iterator_to_array($this->adapter->fetchListing(), false);

    // Atos de Pessoal, Atos Administrativos e Resoluções ficam de fora.
    expect(array_map(fn($i) => $i->meta['id'], $items))->toBe(['1502749', '1502852', '1502841', '1502840'])
        ->and($items[0]->url)->toBe('https://www.diariooficial.rs.gov.br/materia?id=1502749')
        ->and($items[0]->uf)->toBe('RS');

    Http::assertSent(fn(Request $r) => str_contains($r->url(), 'queryString=concurso')
        && str_contains($r->url(), 'dataIni=2026-11-07') && str_contains($r->url(), 'dataFim=2026-11-09'));
});

it('transforma o edital de abertura em concurso estadual', function () {
    $items = collect(iterator_to_array($this->adapter->fetchListing(), false));
    $raw = $this->adapter->fetchDetail($items->first(fn($i) => $i->meta['id'] === '1502749'));

    expect($raw->orgaoNome)->toBe('Fundação Escola Técnica Liberato Salzano Vieira da Cunha')
        ->and($raw->titulo)->toBe('Concurso público — Fundação Escola Técnica Liberato Salzano Vieira da Cunha')
        ->and($raw->esfera)->toBe(Esfera::Estadual)
        ->and($raw->uf)->toBe('RS')
        ->and($raw->statusHint)->toBe(ConcursoStatus::EditalPublicado)
        ->and($raw->resumo)->toContain('Edital de Abertura')
        ->and($raw->publishedAt?->toDateString())->toBe('2026-11-09')
        ->and($raw->confianca)->toBe(0.6);
});

it('ignora retificações, resultados e convocações', function () {
    $items = collect(iterator_to_array($this->adapter->fetchListing(), false));

    $this->adapter->fetchDetail($items->first(fn($i) => $i->meta['id'] === '1502840'));
})->throws(SkipItemException::class);
