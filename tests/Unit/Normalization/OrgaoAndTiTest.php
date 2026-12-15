<?php

declare(strict_types=1);

use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\Poder;
use App\Domain\Normalization\OrgaoClassifier;
use App\Domain\Normalization\TecnicoEnfermagemDetector;
use App\Domain\Normalization\TiDetector;

it('gera chave canônica de órgão para deduplicação', function (string $nome, string $expected) {
    expect(OrgaoClassifier::canonical($nome))->toBe($expected);
})->with([
    ['PMC - Prefeitura de Curitiba', 'prefeitura de curitiba'],
    ['Prefeitura Municipal de Curitiba - PR', 'prefeitura de curitiba'],
    ['Câmara Municipal de Chapecó (SC)', 'camara de chapeco'],
    ['Prefeitura do Rio Grande', 'prefeitura de rio grande'],
    ['Município de Novo Xingu', 'prefeitura de novo xingu'],
    ['Município do Rio Grande/RS', 'prefeitura de rio grande'],
    ['Prefeitura do Município de Curitibanos - SC', 'prefeitura de curitibanos'],
    ['Prefeitura Municipal do Município de Curitibanos', 'prefeitura de curitibanos'],
]);

it('classifica esfera e poder', function (string $nome, ?Esfera $esfera, Poder $poder) {
    expect(OrgaoClassifier::esfera($nome))->toBe($esfera)
        ->and(OrgaoClassifier::poder($nome))->toBe($poder);
})->with([
    ['Prefeitura de Quedas do Iguaçu', Esfera::Municipal, Poder::Executivo],
    ['Câmara de Quatro Barras', Esfera::Municipal, Poder::Legislativo],
    ['Tribunal de Justiça do Paraná', Esfera::Estadual, Poder::Judiciario],
    ['DETRAN PR', Esfera::Estadual, Poder::Executivo],
    ['IFPR - Instituto Federal do Paraná', Esfera::Federal, Poder::Executivo],
    ['IBGE', Esfera::Federal, Poder::Executivo],
    ['Ministério Público do Estado do Maranhão', Esfera::Estadual, Poder::MinisterioPublico],
    ['Tribunal de Contas do Estado de Santa Catarina', Esfera::Estadual, Poder::TribunalDeContas],
]);

it('extrai o município do nome do órgão', function () {
    expect(OrgaoClassifier::municipioFromNome('Prefeitura de Quedas do Iguaçu'))->toBe('Quedas do Iguaçu')
        ->and(OrgaoClassifier::municipioFromNome('Câmara Municipal de São José dos Pinhais - PR'))->toBe('São José dos Pinhais')
        ->and(OrgaoClassifier::municipioFromNome('IBGE'))->toBeNull();
});

it('detecta cargos de TI', function (string $cargo, bool $expected) {
    expect(TiDetector::isTi($cargo))->toBe($expected);
})->with([
    ['Analista de Sistemas', true],
    ['Técnico em Informática', true],
    ['Analista de Tecnologia da Informação', true],
    ['Desenvolvedor Full Stack', true],
    ['Analista de Segurança da Informação', true],
    ['Administrador de Banco de Dados', true],
    ['Professor de Matemática', false],
    ['Agente Administrativo', false],
    ['Técnico em Enfermagem', false],
    ['Professor de Informática', false],
    ['Instrutor de Informática', false],
]);

it('detecta cargos de Técnico em Enfermagem', function (string $cargo, bool $expected) {
    expect(TecnicoEnfermagemDetector::matches($cargo))->toBe($expected);
})->with([
    ['Técnico em Enfermagem', true],
    ['Técnico de Enfermagem I', true],
    ['TÉCNICO(A) DE ENFERMAGEM', true],
    ['Téc. em Enfermagem do Trabalho', true],
    ['Enfermeiro', false],
    ['Auxiliar de Enfermagem', false],
    ['Técnico em Radiologia', false],
]);

it('lê sinais de status e tipo em manchetes', function (string $title, ?ConcursoStatus $status, string $tipo) {
    expect(TitleSignals::status($title))->toBe($status)
        ->and(TitleSignals::tipo($title))->toBe($tipo);
})->with([
    ['Câmara de Quatro Barras - PR reabre inscrições para concurso público', ConcursoStatus::EditalPublicado, TitleSignals::TIPO_CONCURSO],
    ['Concurso DETRAN Paraná deverá ter edital publicado em breve', ConcursoStatus::Previsto, TitleSignals::TIPO_CONCURSO],
    ['Concurso CGU é autorizado com 60 vagas', ConcursoStatus::Autorizado, TitleSignals::TIPO_CONCURSO],
    ['Ministério da Saúde define banca organizadora de próximo seletivo', ConcursoStatus::BancaDefinida, TitleSignals::TIPO_SELETIVO],
    ['Prefeitura de X suspende concurso', ConcursoStatus::Suspenso, TitleSignals::TIPO_CONCURSO],
    ['Prefeitura de Curitiba - PR retifica concursos públicos', ConcursoStatus::EditalPublicado, TitleSignals::TIPO_CONCURSO],
    // Notícias de etapas depois da abertura: o concurso não é novo, só é novo para o radar.
    ['Concurso Brusque SC: resultado final disponível!', ConcursoStatus::ProvasRealizadas, TitleSignals::TIPO_CONCURSO],
    ['Concurso TJ PR Juiz: resultado final do certame é publicado!', ConcursoStatus::ProvasRealizadas, TitleSignals::TIPO_CONCURSO],
    ['Prefeitura de X convoca aprovados do processo seletivo', ConcursoStatus::ProvasRealizadas, TitleSignals::TIPO_SELETIVO],
    ['Concurso Curitiba PR: provas de nível superior domingo (6/12)!', ConcursoStatus::InscricoesEncerradas, TitleSignals::TIPO_CONCURSO],
    ['Concurso PC MA: locais de prova divulgados', ConcursoStatus::InscricoesEncerradas, TitleSignals::TIPO_CONCURSO],
]);

it('a manchete decide o tipo antes do resumo', function () {
    // PCI, Balneário Camboriú: o resumo citava a "seleção", a manchete diz concurso.
    expect(TitleSignals::tipo('Prefeitura de Balneário Camboriú - SC abre concurso para Guarda Municipal', 'A seleção terá cinco etapas.'))
        ->toBe(TitleSignals::TIPO_CONCURSO)
        ->and(TitleSignals::tipo('Prefeitura de Canela abre processo seletivo', 'Concurso público anterior foi homologado.'))
        ->toBe(TitleSignals::TIPO_SELETIVO)
        // Manchete sem nenhum dos dois: o resumo desempata.
        ->and(TitleSignals::tipo('Prefeitura de Canela abre 20 vagas', 'Processo seletivo simplificado para contratação temporária.'))
        ->toBe(TitleSignals::TIPO_SELETIVO);
});
