<?php

declare(strict_types=1);

use App\Application\Collection\Exceptions\SourceException;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Adapters\DiarioOficialUniaoAdapter;
use App\Infrastructure\Sources\Http\InlabsSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Zip como os do INLabs: um XML por matéria. */
function douZip(array $fixtures): string
{
    $path = tempnam(sys_get_temp_dir(), 'douzip');
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach ($fixtures as $f) {
        $zip->addFromString($f, fixtureContents("dou/{$f}"));
    }
    $zip->addFromString('imagem.jpg', 'não é XML');
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

function douAdapter(array $config = [], ?InlabsSettings $settings = null): DiarioOficialUniaoAdapter
{
    $source = makeSource(DiarioOficialUniaoAdapter::class, ['base_url' => 'https://inlabs.in.gov.br']);

    return app(DiarioOficialUniaoAdapter::class, [
        'source' => $source,
        'inlabs' => $settings ?? new InlabsSettings('conta@example.test', 'segredo'),
        'config' => ['ufs' => ['PR', 'SC', 'RS', 'MA'], 'secoes' => ['DO1', 'DO3'], 'dias_retroativos' => 0, ...$config],
    ]);
}

const DOU_TODAS = ['ufpr-abertura.xml', 'ufmg-abertura.xml', 'bacen-abertura.xml', 'ufsc-homologacao.xml',
    'ifma-seletivo.xml', 'ufpel-hospital.xml', 'mgi-autorizacao.xml', 'mgi-outra-portaria.xml'];

beforeEach(function () {
    Storage::fake('local');
    Cache::flush();
    Http::preventStrayRequests();
    $this->travelTo('2026-11-19 07:30:00');
});

it('lê só as aberturas e autorizações de órgãos das UFs monitoradas ou nacionais', function () {
    $items = collect(douAdapter()->parseZip(douZip(DOU_TODAS)))->keyBy('externalId');

    // UFMG (outro estado), homologação e prorrogação ficam de fora.
    expect($items->keys()->sort()->values()->all())->toBe(['dou:70001', 'dou:70003', 'dou:70005', 'dou:70006', 'dou:70007'])
        ->and($items['dou:70001']->uf)->toBe('PR')
        ->and($items['dou:70003']->uf)->toBeNull()
        ->and($items['dou:70003']->meta['nacional'])->toBeTrue()
        ->and($items['dou:70005']->uf)->toBe('MA')
        ->and($items['dou:70006']->uf)->toBe('RS')
        ->and($items['dou:70007']->meta['tipo_materia'])->toBe('autorizacao')
        ->and($items['dou:70007']->meta['orgao'])->toBe('Agência Nacional de Proteção de Dados');
});

it('transforma o edital em concurso federal com datas, taxa e salário', function () {
    $adapter = douAdapter();
    $item = collect($adapter->parseZip(douZip(['ufpr-abertura.xml'])))->first();
    $raw = $adapter->fetchDetail($item);

    expect($raw->orgaoNome)->toBe('Universidade Federal do Paraná')
        ->and($raw->titulo)->toBe('Concurso público — Universidade Federal do Paraná')
        ->and($raw->esfera)->toBe(Esfera::Federal)
        ->and($raw->uf)->toBe('PR')
        ->and($raw->statusHint)->toBe(ConcursoStatus::EditalPublicado)
        ->and($raw->numeroEdital)->toBe('85/2026')
        ->and($raw->inscricaoInicio?->toDateString())->toBe('2026-11-24')
        ->and($raw->inscricaoFim?->toDateString())->toBe('2026-12-15')
        ->and($raw->dataProva?->toDateString())->toBe('2027-02-01')
        ->and($raw->taxaMin)->toBe(12000)
        ->and($raw->publishedAt?->toDateString())->toBe('2026-11-19')
        ->and($raw->documents)->toBe([])
        ->and($raw->url)->toContain('pesquisa.in.gov.br')
        ->and($raw->url)->toEndWith('#materia-70001');
});

it('marca a portaria de autorização como concurso autorizado, sem cargos', function () {
    $adapter = douAdapter();
    $raw = $adapter->fetchDetail(collect($adapter->parseZip(douZip(['mgi-autorizacao.xml'])))->first());

    expect($raw->statusHint)->toBe(ConcursoStatus::Autorizado)
        ->and($raw->orgaoNome)->toBe('Agência Nacional de Proteção de Dados')
        ->and($raw->uf)->toBeNull()
        ->and($raw->numeroEdital)->toBeNull()
        ->and($raw->cargos)->toBe([]);
});

it('identifica processo seletivo', function () {
    $adapter = douAdapter();
    $raw = $adapter->fetchDetail(collect($adapter->parseZip(douZip(['ifma-seletivo.xml'])))->first());

    expect($raw->tipo)->toBe('processo_seletivo')
        ->and($raw->orgaoNome)->toBe('Instituto Federal de Educação, Ciência e Tecnologia do Maranhão');
});

it('faz login, baixa cada zip uma vez e trata 404 como edição não publicada', function () {
    Http::fake([
        'inlabs.in.gov.br/robots.txt' => Http::response('', 404),
        'inlabs.in.gov.br/logar.php' => Http::response('<html>ok</html>', 200, ['Set-Cookie' => 'inlabs_session_cookie=abc123; path=/']),
        'inlabs.in.gov.br/index.php?p=2026-11-19&dl=2026-11-19-DO3.zip' => Http::response(douZip(['ufpr-abertura.xml']), 200, ['Content-Type' => 'application/zip']),
        'inlabs.in.gov.br/index.php?p=2026-11-19&dl=2026-11-19-DO1.zip' => Http::response('', 404),
    ]);

    $items = iterator_to_array(douAdapter()->fetchListing(), false);
    expect($items)->toHaveCount(1);

    Http::assertSent(fn(Request $r) => str_ends_with($r->url(), 'logar.php') && $r['email'] === 'conta@example.test' && $r['password'] === 'segredo');
    Http::assertSent(fn(Request $r) => str_contains($r->url(), 'DO3.zip') && $r->hasHeader('Cookie', 'inlabs_session_cookie=abc123') && $r->hasHeader('origem', '736372697074'));

    // Segunda coleta: o DO3 já foi lido; o DO1 (404) é tentado de novo.
    $sent = count(Http::recorded());
    expect(iterator_to_array(douAdapter()->fetchListing(), false))->toBe([]);
    $again = collect(Http::recorded())->slice($sent)->map(fn($pair) => $pair[0]->url());
    expect($again->filter(fn($u) => str_contains($u, '.zip'))->values()->all())->toBe(['https://inlabs.in.gov.br/index.php?p=2026-11-19&dl=2026-11-19-DO1.zip']);
});

it('falha com mensagem clara quando o login não devolve o cookie', function () {
    Http::fake([
        'inlabs.in.gov.br/robots.txt' => Http::response('', 404),
        'inlabs.in.gov.br/logar.php' => Http::response('<html>Usuário ou senha inválidos</html>', 200),
    ]);

    iterator_to_array(douAdapter()->fetchListing(), false);
})->throws(SourceException::class, 'Login no INLabs falhou');

it('trata o HTML no lugar do zip como edição que não saiu, depois de renovar o login uma vez', function () {
    // Edição inexistente (sábado, extra que não saiu): o INLabs devolve a página inicial com 200, não 404.
    Http::fake([
        'inlabs.in.gov.br/robots.txt' => Http::response('', 404),
        'inlabs.in.gov.br/logar.php' => Http::response('ok', 200, ['Set-Cookie' => 'inlabs_session_cookie=abc123; path=/']),
        'inlabs.in.gov.br/index.php*' => Http::response('<html>Seja bem vindo ao Portal INLABS</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    expect(iterator_to_array(douAdapter()->fetchListing(), false))->toBe([]);

    $urls = collect(Http::recorded())->map(fn($pair) => $pair[0]->url());
    expect($urls->filter(fn($u) => str_ends_with($u, 'logar.php'))->count())->toBe(2)
        ->and($urls->filter(fn($u) => str_contains($u, '.zip'))->count())->toBe(3);
});

it('com a sessão comprovada por um zip, o HTML de outra edição não renova o login', function () {
    Http::fake([
        'inlabs.in.gov.br/robots.txt' => Http::response('', 404),
        'inlabs.in.gov.br/logar.php' => Http::response('ok', 200, ['Set-Cookie' => 'inlabs_session_cookie=abc123; path=/']),
        'inlabs.in.gov.br/index.php?p=2026-11-19&dl=2026-11-19-DO1.zip' => Http::response(douZip(['ufpr-abertura.xml']), 200, ['Content-Type' => 'application/zip']),
        'inlabs.in.gov.br/index.php?p=2026-11-19&dl=2026-11-19-DO3.zip' => Http::response('<html>Seja bem vindo</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    expect(iterator_to_array(douAdapter()->fetchListing(), false))->toHaveCount(1);

    $urls = collect(Http::recorded())->map(fn($pair) => $pair[0]->url());
    expect($urls->filter(fn($u) => str_ends_with($u, 'logar.php'))->count())->toBe(1);
});

it('sem credenciais não faz requisição e a saúde explica o motivo', function () {
    $adapter = douAdapter(settings: new InlabsSettings());

    expect($adapter->health()->ok)->toBeFalse()
        ->and($adapter->health()->message)->toContain('INLABS_EMAIL');
    iterator_to_array($adapter->fetchListing(), false);
})->throws(SourceException::class, 'Credenciais do INLabs');
