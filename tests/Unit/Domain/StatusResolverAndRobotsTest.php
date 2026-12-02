<?php

declare(strict_types=1);

use App\Domain\Concursos\StatusResolver;
use App\Domain\Enums\ConcursoStatus as S;
use App\Infrastructure\Sources\Http\RobotsTxt;
use Carbon\CarbonImmutable;

it('deduz o status pelas datas', function (?S $hint, ?string $inicio, ?string $fim, ?string $prova, S $expected) {
    $d = fn(?string $v) => $v === null ? null : CarbonImmutable::parse($v);

    expect(StatusResolver::resolve($hint, $d($inicio), $d($fim), $d($prova), CarbonImmutable::parse('2026-11-11')))->toBe($expected);
})->with([
    'abertas' => [null, '2026-11-01', '2026-11-30', null, S::InscricoesAbertas],
    'último dia ainda aberto' => [null, '2026-11-01', '2026-11-11', null, S::InscricoesAbertas],
    'ainda vai abrir' => [null, '2026-11-20', '2026-12-20', null, S::EditalPublicado],
    'encerradas' => [null, '2026-10-01', '2026-11-10', '2026-12-01', S::InscricoesEncerradas],
    'prova já foi' => [null, '2026-09-01', '2026-10-01', '2026-11-01', S::ProvasRealizadas],
    'previsto sem datas' => [S::Previsto, null, null, null, S::Previsto],
    'suspenso vence datas' => [S::Suspenso, '2026-11-01', '2026-11-30', null, S::Suspenso],
    'sem nada' => [null, null, null, null, S::EditalPublicado],
    // Notícia de resultado de concurso antigo: só a data da prova, que já passou.
    'só prova, já passou' => [S::EditalPublicado, null, null, '2026-08-23', S::ProvasRealizadas],
    'só prova, ainda vem' => [S::InscricoesEncerradas, null, null, '2026-12-06', S::InscricoesEncerradas],
    'encerradas e notícia de resultado' => [S::ProvasRealizadas, '2026-09-01', '2026-10-01', null, S::ProvasRealizadas],
]);

it('respeita robots.txt', function () {
    $robots = RobotsTxt::parse(fixtureContents('robots/pci.txt'), 'RadarConcursosBot/1.0');

    expect($robots->isAllowed('https://www.pciconcursos.com.br/concursos/sul/'))->toBeTrue()
        ->and($robots->isAllowed('https://www.pciconcursos.com.br/noticias/x'))->toBeTrue()
        ->and($robots->isAllowed('https://www.pciconcursos.com.br/pdf/edital.pdf'))->toBeFalse()
        ->and($robots->isAllowed('https://www.pciconcursos.com.br/arquivo.php'))->toBeFalse()
        ->and($robots->isAllowed('https://www.pciconcursos.com.br/x/edital.pdf'))->toBeFalse();
});

it('aplica o grupo específico do user-agent e a regra mais longa', function () {
    $txt = "User-agent: *\nDisallow: /\n\nUser-agent: RadarConcursosBot\nDisallow: /privado/\nAllow: /privado/publico\n";
    $robots = RobotsTxt::parse($txt, 'RadarConcursosBot/1.0 (+contato)');

    expect($robots->isAllowed('https://x.test/concursos'))->toBeTrue()
        ->and($robots->isAllowed('https://x.test/privado/a'))->toBeFalse()
        ->and($robots->isAllowed('https://x.test/privado/publico/1'))->toBeTrue()
        ->and(RobotsTxt::parse($txt, 'OutroBot')->isAllowed('https://x.test/concursos'))->toBeFalse();
});
