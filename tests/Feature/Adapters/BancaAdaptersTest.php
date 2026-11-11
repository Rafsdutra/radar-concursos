<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Enums\DocumentType;
use App\Infrastructure\Sources\Adapters\Bancas\AbstractBancaAdapter;
use App\Infrastructure\Sources\Adapters\Bancas\LaSalleAdapter;
use App\Infrastructure\Sources\Adapters\Bancas\ObjetivaAdapter;
use App\Infrastructure\Sources\Adapters\Bancas\SousandradeAdapter;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

function latin1Crawler(string $path, string $url): Crawler
{
    return ObjetivaAdapter::utf8Crawler((string) mb_convert_encoding(fixtureContents($path), 'UTF-8', 'ISO-8859-1'), $url);
}

it('classifica as publicações pelo título', function (string $title, DocumentType $type) {
    expect(AbstractBancaAdapter::documentType($title))->toBe($type);
})->with([
    ['EDITAL Nº 01/2026 - Edital de Abertura das Inscrições', DocumentType::Edital],
    ['Edital de Abertura nº 197/2026', DocumentType::Edital],
    ['Edital nº 211/2026 - Retificação e Cancelamento de Cargos', DocumentType::Retificacao],
    ['Edital nº 235/2026 - Inscrições Homologadas', DocumentType::Homologacao],
    ['Edital nº 227/2026 - Inscrições Preliminares', DocumentType::Resultado],
    ['Anexo I - Atribuições', DocumentType::Anexo],
]);

it('Objetiva: lista só as UFs monitoradas e lê órgão, município e inscrições', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-11'));
    $source = makeSource(ObjetivaAdapter::class, ['base_url' => 'https://concursos.objetivas.com.br']);
    $adapter = app(ObjetivaAdapter::class, ['source' => $source, 'config' => ['ufs' => ['RS']]]);

    $items = $adapter->parseListing(latin1Crawler('html/bancas/objetiva_listing.html', 'https://concursos.objetivas.com.br/index/abertos/'));
    $soledade = collect($items)->first(fn(RawItem $i) => $i->externalId === '2630');

    expect($items)->not->toBeEmpty()
        ->and(collect($items)->every(fn(RawItem $i) => $i->uf === 'RS'))->toBeTrue()
        ->and($soledade->url)->toBe('https://concursos.objetivas.com.br/informacoes/2630/')
        ->and($soledade->title)->toBe('SOLEDADE/RS - Câmara Municipal - Concurso Público 01/2026');

    $raw = $adapter->parseDetail(latin1Crawler('html/bancas/objetiva_detail.html', $soledade->url), $soledade);
    expect($raw->orgaoNome)->toBe('Câmara Municipal de Soledade')
        ->and($raw->municipioNome)->toBe('Soledade')
        ->and($raw->uf)->toBe('RS')
        ->and($raw->numeroEdital)->toBe('01/2026')
        ->and($raw->inscricaoInicio?->toDateString())->toBe('2026-11-09')
        ->and($raw->inscricaoFim?->toDateString())->toBe('2026-12-09')
        ->and($raw->urlEdital)->toBe('https://anexos-r2.selecao.net.br/uploads/361/concursos/2630/anexos/1f78cd30-be13-4ad8-8da5-ddf9e10d226d.pdf')
        ->and($raw->bancaNome)->toBe('Objetiva Concursos');
});

it('La Salle: lista pela API do WordPress, ignora concursos antigos e lê as publicações', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-11'));
    $source = makeSource(LaSalleAdapter::class, ['base_url' => 'https://fundacaolasalle.org.br']);
    $adapter = app(LaSalleAdapter::class, ['source' => $source, 'config' => ['default_uf' => 'RS', 'max_age_days' => 150]]);

    $items = collect($adapter->parseListing(json_decode(fixtureContents('html/bancas/lasalle_api.json'), true)));
    $ivoti = $items->first(fn(RawItem $i) => str_contains($i->url, 'ivoti19726'));

    expect($items->pluck('url')->all())->not->toContain('https://fundacaolasalle.org.br/concurso/taquara0125/') // 2025
        ->and($ivoti->title)->toBe('Município de Ivoti/RS')
        ->and($ivoti->uf)->toBe('RS');

    $raw = $adapter->parseDetail(fixtureCrawler('html/bancas/lasalle_detail.html', $ivoti->url), $ivoti);
    $tipos = collect($raw->documents)->countBy(fn($d) => $d->tipo->value);

    expect($raw->orgaoNome)->toBe('Prefeitura Municipal de Ivoti')
        ->and($raw->municipioNome)->toBe('Ivoti')
        ->and($raw->numeroEdital)->toBe('197/2026')
        ->and($raw->urlEdital)->toBe('https://fundacaolasalle.org.br/wp-content/uploads/2026/09/ed_abert_v2_ivoti19726.pdf')
        ->and($tipos->get('retificacao'))->toBeGreaterThanOrEqual(1)
        ->and($tipos->get('edital'))->toBeGreaterThanOrEqual(1);
});

it('Sousândrade: lista os cards, lê o cabeçalho e as publicações e ignora concursos parados', function () {
    $source = makeSource(SousandradeAdapter::class, ['base_url' => 'https://fsadu.org.br']);
    $adapter = app(SousandradeAdapter::class, ['source' => $source, 'config' => ['max_age_days' => 150]]);

    $items = collect($adapter->parseListing(fixtureCrawler('html/bancas/fsadu_home.html', 'https://fsadu.org.br/')));
    $ifma = $items->first(fn(RawItem $i) => $i->externalId === '1356');
    expect($items->count())->toBeGreaterThan(3)
        ->and($ifma->uf)->toBe('MA')
        ->and($ifma->title)->toContain('IFMA');

    $info = fixtureCrawler('html/bancas/fsadu_info.html', $ifma->url);
    $pub = fixtureCrawler('html/bancas/fsadu_publicacoes.html', 'https://www.fsaduconcursos.org.br/c/1356/publicacoes.php');

    // Publicações de 2025: com a data de hoje, o concurso já está parado.
    $this->travelTo(CarbonImmutable::parse('2026-11-11'));
    expect(fn() => $adapter->parseDetail($info, $pub, $ifma))->toThrow(SkipItemException::class);

    $this->travelTo(CarbonImmutable::parse('2025-09-01'));
    $raw = $adapter->parseDetail($info, $pub, $ifma);
    expect($raw->orgaoNome)->toContain('Instituto Federal')
        ->and($raw->uf)->toBe('MA')
        ->and($raw->numeroEdital)->toBe('01/2025')
        ->and($raw->urlEdital)->toBe('https://www.fsaduconcursos.org.br/c/1356/get_doc.php?id=1&c=f80a7f4a90f6c04462e545fd55a19c89cceb00bc')
        ->and(count($raw->documents))->toBeGreaterThan(10);
});
