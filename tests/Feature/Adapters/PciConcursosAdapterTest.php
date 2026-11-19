<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawItem;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Adapters\Aggregators\PciConcursosAdapter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->source = makeSource(PciConcursosAdapter::class, ['base_url' => 'https://www.pciconcursos.com.br']);
    $this->adapter = app(PciConcursosAdapter::class, ['source' => $this->source, 'config' => ['ufs' => ['PR', 'SC', 'RS', 'MA']]]);
    $this->today = CarbonImmutable::parse('2026-11-11');
});

it('lê os cards da listagem regional filtrando por UF', function () {
    $items = $this->adapter->parseListing(fixtureCrawler('html/pci_listing_sul.html'), ['PR', 'SC', 'RS']);

    expect($items)->toHaveCount(137)
        ->and(collect($items)->pluck('uf')->unique()->sort()->values()->all())->toBe(['PR', 'RS', 'SC']);

    $first = $items[0];
    expect($first->url)->toBe('https://www.pciconcursos.com.br/noticias/camara-de-quatro-barras-pr-reabre-inscricoes-para-concurso-publico')
        ->and($first->meta['orgao'])->toBe('Câmara de Quatro Barras')
        ->and($first->meta['vagas_texto'])->toBe('17 vagas até R$ 5.403,69')
        ->and($first->meta['escolaridade_texto'])->toBe('Médio / Superior');

    expect($this->adapter->parseListing(fixtureCrawler('html/pci_listing_sul.html'), ['PR']))->toHaveCount(18)
        ->and($this->adapter->parseListing(fixtureCrawler('html/pci_listing_nordeste.html'), ['MA']))->toHaveCount(13);
});

it('interpreta o prazo do card', function (string $text, ?string $inicio, ?string $fim, ?ConcursoStatus $hint) {
    [$a, $b, $h] = $this->adapter->parsePrazo($text, $this->today);

    expect([$a?->toDateString(), $b?->toDateString(), $h])->toBe([$inicio, $fim, $hint]);
})->with([
    ['24/11/2026', null, '2026-11-24', null],
    ['Prorrogado até 24/11/2026', null, '2026-11-24', null],
    ['Reaberto até24/11/2026', null, '2026-11-24', null],
    ['16 a 24/11/2026', '2026-11-16', '2026-11-24', null],
    ['14/11 a 24/11/2026', '2026-11-14', '2026-11-24', null],
    ['Suspenso', null, null, ConcursoStatus::Suspenso],
]);

it('extrai cargos, datas, faixa salarial e taxa da notícia', function () {
    $item = collect($this->adapter->parseListing(fixtureCrawler('html/pci_listing_sul.html'), ['PR']))
        ->first(fn(RawItem $i) => str_contains($i->url, 'quatro-barras'));

    $raw = $this->adapter->parseDetail(fixtureCrawler('html/pci_detail_quatro_barras.html'), $item, $this->today);

    expect($raw->orgaoNome)->toBe('Câmara de Quatro Barras')
        ->and($raw->uf)->toBe('PR')
        ->and($raw->municipioNome)->toBe('Quatro Barras')
        ->and($raw->esfera)->toBe(Esfera::Municipal)
        ->and($raw->inscricaoInicio?->toDateString())->toBe('2026-11-04')
        ->and($raw->inscricaoFim?->toDateString())->toBe('2026-11-24')
        ->and($raw->dataProva?->toDateString())->toBe('2027-01-31')
        ->and([$raw->taxaMin, $raw->taxaMax])->toBe([8000, 12000])
        ->and($raw->vagasTotal)->toBe(17)
        ->and([$raw->salarioFaixa?->min, $raw->salarioFaixa?->max])->toBe([223601, 540369])
        ->and($raw->escolaridades)->toBe([Escolaridade::Medio, Escolaridade::Superior])
        ->and(collect($raw->cargos)->pluck('nome')->all())->toBe([
            'Advogado', 'Assistente de Recursos Humanos', 'Assistente Legislativo',
            'Auxiliar Legislativo', 'Contador', 'Secretário da Mesa Diretiva',
        ])
        ->and($raw->cargos[3]->vagas)->toBe(6)
        // a notícia cita o domínio da banca
        ->and($raw->texto)->toContain('consulpam.com.br');
});

it('soma vagas de ampla concorrência e cotas e marca retificação', function () {
    $item = collect($this->adapter->parseListing(fixtureCrawler('html/pci_listing_sul.html'), ['PR']))
        ->first(fn(RawItem $i) => str_contains($i->url, 'curitiba-pr-retifica'));

    $raw = $this->adapter->parseDetail(fixtureCrawler('html/pci_detail_curitiba.html'), $item, $this->today);
    $agente = collect($raw->cargos)->firstWhere('nome', 'Agente Administrativo');

    expect($raw->retificacao)->toBeTrue()
        ->and($raw->tipo)->toBe('concurso_publico')
        ->and($agente->vagas)->toBe(250)
        ->and($agente->cadastroReserva)->toBeTrue()
        ->and($raw->cargos)->toHaveCount(10);
});

it('lê os cargos de concurso unificado, com as listas agrupadas por órgão', function () {
    // Concurso Unificado do MA (18/11/2026): "os cargos de:" e depois um rótulo por secretaria
    // ("Secretaria de Estado da Educação (SEDUC)") antes de cada lista.
    $item = new RawItem(
        url: 'https://www.pciconcursos.com.br/noticias/sead-ma-abre-concurso-publico-com-salarios-de-ate-14950',
        title: 'SEAD - MA abre concurso público com salários de até R$ 14.950,78',
        uf: 'MA',
        meta: ['orgao' => 'SEAD - MA', 'cargos_texto' => 'Vários Cargos'],
    );

    $raw = $this->adapter->parseDetail(fixtureCrawler('html/pci_detail_sead_ma.html'), $item, CarbonImmutable::parse('2026-11-18'));
    $cargos = collect($raw->cargos)->keyBy('nome');

    expect($raw->cargos)->toHaveCount(41)
        ->and($cargos->sum('vagas'))->toBe(2317)
        ->and($cargos['Professor de Língua Portuguesa']->vagas)->toBe(291)
        ->and($cargos)->toHaveKeys(['Pesquisador em Biologia', 'Auditor, Tecnologia da Informação', 'Assistente Técnico, Técnico em Contabilidade'])
        // Os rótulos dos grupos não viram cargos.
        ->and($cargos->keys()->filter(fn(string $n) => str_starts_with($n, 'Secretaria') || str_starts_with($n, 'Instituto')))->toBeEmpty();
});

it('coleta via HTTP respeitando robots.txt, sem rede real', function () {
    Http::preventStrayRequests();
    Http::fake([
        'www.pciconcursos.com.br/robots.txt' => Http::response(fixtureContents('robots/pci.txt')),
        'www.pciconcursos.com.br/concursos/sul/' => Http::response(fixtureContents('html/pci_listing_sul.html'), 200, ['Content-Type' => 'text/html; charset=utf-8']),
    ]);

    $adapter = app(PciConcursosAdapter::class, ['source' => $this->source, 'config' => ['ufs' => ['SC']]]);
    $items = iterator_to_array($adapter->fetchListing(), false);

    expect($items)->toHaveCount(74);
    Http::assertSent(fn($req) => str_contains($req->header('User-Agent')[0] ?? '', 'RadarConcursosBot'));
});
