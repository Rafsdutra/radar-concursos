<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawItem;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Infrastructure\Sources\Adapters\Aggregators\ConcursosNoBrasilAdapter;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

beforeEach(function () {
    $this->source = makeSource(ConcursosNoBrasilAdapter::class, ['base_url' => 'https://concursosnobrasil.com']);
    $this->adapter = app(ConcursosNoBrasilAdapter::class, ['source' => $this->source, 'config' => []]);
    $this->today = CarbonImmutable::parse('2026-11-11');
});

it('lê a tabela da UF, incluindo previstos e federais', function () {
    $items = collect($this->adapter->parseListing(fixtureCrawler('html/cnb_listing_pr.html'), 'PR'));

    expect($items)->toHaveCount(19)
        ->and($items->where('meta.previsto', true))->toHaveCount(6);

    $ibge = $items->first(fn(RawItem $i) => $i->meta['orgao'] === 'IBGE');
    expect($ibge->uf)->toBeNull() // nacional
        ->and($ibge->meta['vagas_texto'])->toBe('27.279');

    $mariluz = $items->first(fn(RawItem $i) => str_contains($i->url, 'mariluz'));
    expect($mariluz->uf)->toBe('PR');
});

it('extrai cargos em prosa com a escolaridade do parágrafo', function () {
    $item = collect($this->adapter->parseListing(fixtureCrawler('html/cnb_listing_pr.html'), 'PR'))
        ->first(fn(RawItem $i) => str_contains($i->url, 'quedas-do-iguacu'));

    $raw = $this->adapter->parseDetail(fixtureCrawler('html/cnb_detail_quedas.html'), $item, $this->today);
    $cargos = collect($raw->cargos)->keyBy('nome');

    expect($raw->orgaoNome)->toBe('Prefeitura de Quedas do Iguaçu')
        ->and($raw->inscricaoInicio?->toDateString())->toBe('2026-10-24')
        ->and($raw->inscricaoFim?->toDateString())->toBe('2026-11-25')
        ->and($raw->dataProva?->toDateString())->toBe('2026-12-13')
        ->and([$raw->taxaMin, $raw->taxaMax])->toBe([10000, 12000])
        ->and([$raw->salarioFaixa?->min, $raw->salarioFaixa?->max])->toBe([168422, 1199888])
        ->and($raw->vagasTotal)->toBe(140)
        ->and($cargos['Professor']->vagas)->toBe(70)
        ->and($cargos['Professor']->escolaridade)->toBe(Escolaridade::Medio)
        ->and($cargos['Psicólogo']->vagas)->toBe(8)
        ->and($cargos['Psicólogo']->escolaridade)->toBe(Escolaridade::Superior)
        ->and($cargos['Nutricionista']->cadastroReserva)->toBeTrue()
        ->and($raw->urlInscricao)->toContain('concursos.unioeste.br');
});

it('reconhece concurso previsto', function () {
    $item = collect($this->adapter->parseListing(fixtureCrawler('html/cnb_listing_pr.html'), 'PR'))
        ->first(fn(RawItem $i) => str_contains($i->url, 'detran'));

    $raw = $this->adapter->parseDetail(fixtureCrawler('html/cnb_detail_detran_previsto.html'), $item, $this->today);

    expect($raw->statusHint)->toBe(ConcursoStatus::Previsto)
        ->and($raw->orgaoNome)->toBe('DETRAN PR')
        ->and($raw->cargos)->toBe([]);
});

it('mantém sem UF as matérias nacionais e usa a UF da página nas de poucas categorias', function () {
    $todas = implode(' ', array_map(fn($uf) => 'category-' . $uf, ['ac', 'al', 'ap', 'am', 'ba', 'br', 'ce', 'df', 'pr', 'rs', 'sc', 'sp']));
    $html = fn(string $classes) => '<html><main id="conteudo"><article class="post ' . $classes . '"><h1>T</h1><p>Texto.</p></article></main></html>';

    $nacional = new RawItem('https://concursosnobrasil.com/concurso-ibge/', 'IBGE abre edital', uf: null, meta: ['orgao' => 'IBGE', 'uf_pagina' => 'PR']);
    $pge = new RawItem('https://concursosnobrasil.com/concursos/2026/10/22/estagio-pge-rs/', 'PGE RS', uf: null, meta: ['orgao' => 'PGE', 'uf_pagina' => 'RS']);

    expect($this->adapter->parseDetail(new Crawler($html($todas)), $nacional, $this->today)->uf)->toBeNull()
        ->and($this->adapter->parseDetail(new Crawler($html('category-df category-rs')), $pge, $this->today)->uf)->toBe('RS');
});
