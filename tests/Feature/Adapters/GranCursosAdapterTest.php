<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawItem;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\SalaryInfo;
use App\Infrastructure\Sources\Adapters\Aggregators\GranCursosAdapter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->source = makeSource(GranCursosAdapter::class, ['base_url' => 'https://blog.grancursosonline.com.br']);
    $this->adapter = app(GranCursosAdapter::class, ['source' => $this->source, 'config' => []]);
});

it('lê o feed: só notícias de concurso (com etiqueta de situação), do estado configurado ou nacionais', function () {
    $items = $this->adapter->parseListing(fixtureContents('html/gran_feed.xml'), ['PR', 'SC', 'RS', 'MA']);
    $titulos = array_map(fn(RawItem $i) => $i->title, $items);

    expect($items)->toHaveCount(6)
        ->and($titulos)->toContain('Concurso Seduc MA oferta 2.170 vagas + CR; R$ 3,8 mil!')
        ->and($titulos)->toContain('Concurso Unificado Maranhão: 2.263 vagas; até R$ 14,9 mil!')
        // Matéria de carreira, sem etiqueta de situação, e concurso de outro estado ficam de fora.
        ->and($titulos)->not->toContain('Concursos MS: projeto prevê mudanças nas carreiras!')
        // Produto do blog e programa que não é concurso público, mesmo com etiqueta de situação.
        ->and($titulos)->not->toContain('Concurso CFS 2: participe da Revisão de Véspera em 21/11')
        ->and($titulos)->not->toContain('Residência Hospital de Amor de Barretos 2027: bolsa de R$ 4 mil')
        ->and(collect($items)->firstWhere('title', 'Concurso Metrô DF: AUTORIZADO. 224 vagas + 672 CR; iniciais de até R$ 30 mil'))->toBeNull()
        ->and(collect($items)->pluck('uf')->unique()->sort()->values()->all())->toBe([null, 'MA', 'PR', 'SC']);
});

it('lê a matéria: cargos e vagas das tabelas, salário do grupo, datas e taxa; ignora o índice e o concurso anterior', function () {
    $item = collect($this->adapter->parseListing(fixtureContents('html/gran_feed.xml'), ['MA']))
        ->first(fn(RawItem $i) => str_contains($i->url, 'seduc-ma'));

    $raw = $this->adapter->parseDetail(fixtureCrawler('html/gran_detail_seduc_ma.html', $item->url), $item, CarbonImmutable::parse('2026-11-19'));
    $cargos = collect($raw->cargos)->keyBy('nome');

    expect($raw->orgaoNome)->toBe('Seduc MA')
        ->and($raw->uf)->toBe('MA')
        ->and($raw->esfera)->toBe(Esfera::Estadual)
        ->and($raw->statusHint)->toBe(ConcursoStatus::EditalPublicado)
        ->and($raw->inscricaoInicio?->toDateString())->toBe('2026-12-14')
        ->and($raw->inscricaoFim?->toDateString())->toBe('2027-01-29')
        ->and($raw->dataProva?->toDateString())->toBe('2027-04-04')
        ->and([$raw->taxaMin, $raw->taxaMax])->toBe([12000, 12000])
        ->and($raw->publishedAt?->toDateString())->toBe('2026-11-19')
        ->and($raw->cargos)->toHaveCount(18)
        ->and($cargos->sum('vagas'))->toBe(2170)
        ->and($cargos['Professor — Língua Portuguesa']->vagas)->toBe(291)
        // "Professor — todas as áreas de atuação" vira o salário de cada área, não um cargo.
        ->and($cargos['Professor — Língua Portuguesa']->salario?->base)->toBe(383625)
        ->and($cargos['Especialista em Educação — Supervisão Escolar']->salario?->base)->toBe(191812)
        ->and($cargos->keys()->filter(fn(string $n) => str_contains($n, 'todas as áreas') || str_contains($n, 'Situação atual')))->toBeEmpty();
});

it('tira o órgão da manchete', function (string $manchete, string $orgao) {
    expect(GranCursosAdapter::orgaoFromHeadline($manchete))->toBe($orgao);
})->with([
    ['Concurso Seduc MA oferta 2.170 vagas + CR; R$ 3,8 mil!', 'Seduc MA'],
    ['Concurso SES RJ 2026: 226 vagas; até R$ 7,1 mil! Provas aplicadas', 'SES RJ'],
    ['Concurso IMA SC: edital publicado e salários de até R$ 12,3 mil', 'IMA SC'],
    ['Concurso CRN PR: banca Quadrix é contratada para novo certame', 'CRN PR'],
]);

it('aplica o salário de "todas as áreas" só a quem não tem salário', function () {
    $cargos = GranCursosAdapter::applyGroupSalaries([
        new RawCargo('Professor — todas as áreas de atuação', salario: new SalaryInfo(base: 383625)),
        new RawCargo('Professor — Arte', 79),
        new RawCargo('Professor — Libras', 3, salario: new SalaryInfo(base: 400000)),
        new RawCargo('Especialista em Educação', 170),
    ]);

    expect(array_map(fn(RawCargo $c) => [$c->nome, $c->salario?->base], $cargos))->toBe([
        ['Professor — Arte', 383625],
        ['Professor — Libras', 400000],
        ['Especialista em Educação', null],
    ]);
});

it('coleta o feed via HTTP respeitando robots.txt, sem rede real', function () {
    Http::preventStrayRequests();
    Http::fake([
        'blog.grancursosonline.com.br/robots.txt' => Http::response(fixtureContents('robots/gran.txt')),
        'blog.grancursosonline.com.br/feed/?paged=2' => Http::response('<?xml version="1.0"?><rss><channel></channel></rss>', 200, ['Content-Type' => 'application/rss+xml']),
        'blog.grancursosonline.com.br/feed/' => Http::response(fixtureContents('html/gran_feed.xml'), 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    $adapter = app(GranCursosAdapter::class, ['source' => $this->source, 'config' => ['ufs' => ['MA']]]);
    $items = iterator_to_array($adapter->fetchListing(), false);

    expect(collect($items)->pluck('uf')->unique()->sort()->values()->all())->toBe([null, 'MA']);
    Http::assertSent(fn($req) => str_contains($req->header('User-Agent')[0] ?? '', 'RadarConcursosBot'));
});
