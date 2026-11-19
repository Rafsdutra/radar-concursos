<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Adapters\DiariosEstaduais\DiarioOficialPrAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'www.dioe.pr.gov.br/robots.txt' => Http::response('', 404),
        'www.dioe.pr.gov.br/busca/busca/buscar/*' => Http::response(fixtureContents('json/dioe_pr_busca.json'), 200, ['Content-Type' => 'application/json']),
    ]);
    $this->travelTo('2026-11-13 07:30:00');

    $source = makeSource(DiarioOficialPrAdapter::class, ['base_url' => 'https://www.dioe.pr.gov.br']);
    $this->adapter = app(DiarioOficialPrAdapter::class, ['source' => $source, 'config' => ['termos' => ['abertura de inscrições'], 'dias_retroativos' => 2]]);
    $this->item = new RawItem('https://www.dioe.pr.gov.br/portal/edicoes/download/17479/12', 'DIOE-PR', 'dioe-pr:17479:12', 'PR', ['data' => '2026-11-18']);
});

it('vira um item por página encontrada, com o link do PDF da página', function () {
    $items = collect(iterator_to_array($this->adapter->fetchListing(), false))->keyBy('externalId');

    expect($items->keys()->all())->toBe(['dioe-pr:17461:42', 'dioe-pr:17461:33', 'dioe-pr:17428:46', 'dioe-pr:17396:60'])
        ->and($items['dioe-pr:17461:33']->url)->toBe('https://www.dioe.pr.gov.br/portal/edicoes/download/17461/33')
        ->and($items['dioe-pr:17461:33']->meta['data'])->toBe('2026-11-13');

    Http::assertSent(fn(Request $r) => str_contains($r->url(), '/query/0/di:2026-11-11/df:2026-11-13/')
        && str_contains($r->url(), 'q=%22abertura%20de%20inscri%C3%A7%C3%B5es%22'));
});

it('lê a abertura do teste seletivo com o órgão do cabeçalho', function () {
    $raw = $this->adapter->toConcurso($this->item, fixtureContents('text/dioe_pr_sintetico_teste_seletivo.txt'));

    expect($raw->orgaoNome)->toBe('Secretaria de Estado da Saúde')
        ->and($raw->resumo)->toBe('TESTE SELETIVO — EDITAL Nº 15/2026 – SESA')
        ->and($raw->tipo)->toBe('processo_seletivo')
        ->and($raw->numeroEdital)->toBe('15/2026')
        ->and($raw->uf)->toBe('PR')
        ->and($raw->esfera)->toBe(Esfera::Estadual)
        ->and($raw->inscricaoInicio?->toDateString())->toBe('2026-11-24')
        ->and($raw->inscricaoFim?->toDateString())->toBe('2026-12-05');
});

it('pula vestibular (seleção de alunos, não de servidores)', function () {
    $this->adapter->toConcurso($this->item, fixtureContents('text/dioe_pr_20261113_p33.txt'), fixtureContents('text/dioe_pr_20261113_p32.txt'));
})->throws(SkipItemException::class);
