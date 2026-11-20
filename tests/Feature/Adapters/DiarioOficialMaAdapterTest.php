<?php

declare(strict_types=1);

use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Adapters\DiariosEstaduais\DiarioOficialMaAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'www.diariooficial.ma.gov.br/robots.txt' => Http::response('', 404),
        'www.diariooficial.ma.gov.br/ajax.busca.php*' => Http::response(fixtureContents('json/doe_ma_busca.json'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
    ]);
    $this->travelTo('2026-11-18 07:30:00');

    $source = makeSource(DiarioOficialMaAdapter::class, ['base_url' => 'https://www.diariooficial.ma.gov.br']);
    $this->adapter = app(DiarioOficialMaAdapter::class, ['source' => $source, 'config' => ['termos' => ['abertura de inscrições'], 'dias_retroativos' => 2]]);
});

it('vira um item por página de edição com trecho encontrado', function () {
    $items = collect(iterator_to_array($this->adapter->fetchListing(), false))->keyBy('externalId');

    expect($items->keys()->sort()->values()->all())->toBe(['doe-ma:EX20261117:38', 'doe-ma:EX20261118:15', 'doe-ma:EX20261118:50'])
        ->and($items['doe-ma:EX20261118:15']->url)->toBe('https://www.diariooficial.ma.gov.br/download.php?arq=EX20261118#page=15')
        ->and($items['doe-ma:EX20261118:15']->meta['data'])->toBe('2026-11-18')
        ->and($items['doe-ma:EX20261118:15']->uf)->toBe('MA');

    Http::assertSent(fn(Request $r) => str_contains($r->url(), 'datai=2026-11-16') && str_contains($r->url(), 'dataf=2026-11-18'));
});

it('lê o edital do concurso unificado na página do diário', function () {
    $item = collect(iterator_to_array($this->adapter->fetchListing(), false))->firstWhere('externalId', 'doe-ma:EX20261118:15');
    $raw = $this->adapter->toConcurso($item, fixtureContents('text/doe_ma_20261118_p15-17.txt'), fixtureContents('text/doe_ma_20261118_p14.txt'));

    expect($raw->orgaoNome)->toBe('Secretaria de Estado da Administração')
        ->and($raw->titulo)->toBe('Concurso público — Secretaria de Estado da Administração')
        ->and($raw->resumo)->toBe('CONCURSO PÚBLICO — EDITAL Nº 01/2026 DE ABERTURA DE INSCRIÇÕES')
        ->and($raw->numeroEdital)->toBe('01/2026')
        ->and($raw->esfera)->toBe(Esfera::Estadual)
        ->and($raw->statusHint)->toBe(ConcursoStatus::EditalPublicado)
        ->and($raw->publishedAt?->toDateString())->toBe('2026-11-18')
        ->and($raw->texto)->toContain('Fundação Carlos Chagas');
});

it('pula a página que só cita o edital de abertura no meio de outro texto', function () {
    $item = collect(iterator_to_array($this->adapter->fetchListing(), false))->first();

    $this->adapter->toConcurso($item, fixtureContents('text/doe_ma_20261118_p14.txt'));
})->throws(SkipItemException::class);

it('pula o resultado final que vem logo abaixo do título do seletivo', function () {
    $item = collect(iterator_to_array($this->adapter->fetchListing(), false))->first();

    // Página real: "PROCESSO SELETIVO SIMPLIFICADO / EDITAL 136/2026 / RESULTADO FINAL", ao lado de
    // um texto do DETRAN que cita um "Edital de Abertura".
    expect(fn() => $this->adapter->toConcurso($item, fixtureContents('text/doe_ma_20261117_p46.txt'), fixtureContents('text/doe_ma_20261117_p45.txt')))
        ->toThrow(SkipItemException::class, 'RESULTADO FINAL');
});

it('junta o nome do órgão quebrado em duas linhas', function () {
    $item = collect(iterator_to_array($this->adapter->fetchListing(), false))->first();
    $text = implode("\n", [
        'SECRETARIA DE ESTADO DE ADMINISTRAÇÃO',
        'PENITENCIÁRIA',
        'PROCESSO SELETIVO SIMPLIFICADO',
        'EDITAL Nº 140/2026 DE ABERTURA DE INSCRIÇÕES',
        'O Secretário de Estado da Administração Penitenciária torna pública a realização de processo seletivo simplificado.',
        'As inscrições estarão abertas de 20/11/2026 a 30/11/2026.',
    ]);

    $raw = $this->adapter->toConcurso($item, $text);

    expect($raw->orgaoNome)->toBe('Secretaria de Estado de Administração Penitenciária')
        ->and($raw->titulo)->toBe('Processo seletivo — Secretaria de Estado de Administração Penitenciária')
        ->and($raw->numeroEdital)->toBe('140/2026');
});
