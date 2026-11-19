<?php

declare(strict_types=1);

use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Adapters\DiariosEstaduais\DiarioOficialScAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const SC_JORNAL = ['cdJornal' => 4720, 'vlNumero' => '22884', 'dtPublicacao' => '2026-11-18T00:00:00.000Z', 'dsArquivo' => '/2026/20261118/Jornal/22884.pdf'];

const SC_PAGINA = <<<'TXT'
18.11.2026 - QUARTA-FEIRA
SECRETARIA DE ESTADO DA ADMINISTRAÇÃO
CONCURSO PÚBLICO
EDITAL Nº 03/2026 – SEA
O Secretário de Estado da Administração torna pública a abertura das inscrições do Concurso
Público para o cargo de Analista Técnico em Gestão Pública.
As inscrições estarão abertas de 01/12/2026 a 30/12/2026.
TXT;

const SC_ANUNCIO = <<<'TXT'
processo seletivo
médico(a) regulador(a) das Urgências – samU
inscrições até o dia 19/11/2026: www.fahece.org.br
Trabalhe conosco – Edital 576/26
TXT;

beforeEach(function () {
    Storage::fake('local');
    Cache::flush();
    Http::preventStrayRequests();
    $this->travelTo('2026-11-18 07:30:00');
    $source = makeSource(DiarioOficialScAdapter::class, ['base_url' => 'https://portal.doe.sea.sc.gov.br']);
    $this->adapter = app(DiarioOficialScAdapter::class, ['source' => $source, 'config' => ['dias_retroativos' => 1]]);
});

it('baixa cada edição publicada uma vez e só fica com as páginas que têm título de abertura', function () {
    Http::fake([
        'portal.doe.sea.sc.gov.br/robots.txt' => Http::response('', 404),
        'portal.doe.sea.sc.gov.br/apis/jornal/*' => Http::response(fixtureContents('json/doe_sc_jornais.json'), 200, ['Content-Type' => 'application/json']),
        'portal.doe.sea.sc.gov.br/repositorio/*' => Http::response('', 404),
    ]);

    expect(iterator_to_array($this->adapter->fetchListing(), false))->toBe([]);
    Http::assertSent(fn(Request $r) => str_contains($r->url(), 'dtStart=2026-11-17%2000%3A00%3A00'));
    Http::assertSent(fn(Request $r) => $r->url() === 'https://portal.doe.sea.sc.gov.br/repositorio/2026/20261118/Jornal/22884-A.pdf');

    $items = $this->adapter->pagesWithAbertura(SC_JORNAL, "capa\f" . SC_PAGINA . "\f" . 'outra página');
    expect($items)->toHaveCount(1)
        ->and($items[0]->externalId)->toBe('doe-sc:22884:2')
        ->and($items[0]->url)->toBe('https://portal.doe.sea.sc.gov.br/repositorio/2026/20261118/Jornal/22884.pdf#page=2')
        ->and($items[0]->meta['data'])->toBe('2026-11-18');
});

it('lê a abertura do concurso estadual na página', function () {
    $item = $this->adapter->pagesWithAbertura(SC_JORNAL, SC_PAGINA)[0];
    $raw = $this->adapter->fetchDetail($item);

    expect($raw->orgaoNome)->toBe('Secretaria de Estado da Administração')
        ->and($raw->resumo)->toBe('CONCURSO PÚBLICO — EDITAL Nº 03/2026 – SEA')
        ->and($raw->numeroEdital)->toBe('03/2026')
        ->and($raw->uf)->toBe('SC')
        ->and($raw->esfera)->toBe(Esfera::Estadual)
        ->and($raw->inscricaoFim?->toDateString())->toBe('2026-12-30');
});

it('pula anúncio de vaga que não é abertura de seleção pública', function () {
    $item = $this->adapter->pagesWithAbertura(SC_JORNAL, SC_ANUNCIO)[0];

    $this->adapter->fetchDetail($item);
})->throws(SkipItemException::class);
