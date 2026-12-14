<?php

declare(strict_types=1);

use App\Domain\Normalization\FederalUfLocator;

const MONITORADAS = ['PR', 'SC', 'RS', 'MA'];

it('localiza o concurso federal', function (string $orgao, string $texto, ?array $esperado) {
    expect(FederalUfLocator::locate($orgao, $texto, MONITORADAS))->toBe($esperado);
})->with([
    'estado no nome' => ['Ministério da Educação/Universidade Federal do Paraná', '', ['uf' => 'PR', 'nacional' => false]],
    'gentílico' => ['Ministério da Educação/Instituto Federal Catarinense', '', ['uf' => 'SC', 'nacional' => false]],
    'RS antes de "federal do rio grande"' => ['Ministério da Educação/Universidade Federal do Rio Grande do Sul', '', ['uf' => 'RS', 'nacional' => false]],
    'FURG' => ['Ministério da Educação/Universidade Federal do Rio Grande', '', ['uf' => 'RS', 'nacional' => false]],
    'RN não é RS' => ['Ministério da Educação/Universidade Federal do Rio Grande do Norte', 'Natal/RN', null],
    'instituição sem estado no nome' => ['Ministério da Educação/Universidade Federal de Pelotas', '', ['uf' => 'RS', 'nacional' => false]],
    'TRT por região' => ['Poder Judiciário/Justiça do Trabalho/Tribunal Regional do Trabalho da 9ª Região', '', ['uf' => 'PR', 'nacional' => false]],
    'outro estado' => ['Ministério da Educação/Universidade Federal de Minas Gerais', 'Curitiba/PR', null],
    'local sem estado, cidade monitorada no texto' => ['Ministério da Saúde/Hospital Federal X', 'lotação em Chapecó - SC e Xanxerê (SC)', ['uf' => 'SC', 'nacional' => false]],
    'local sem citação monitorada' => ['Ministério da Educação/Universidade Federal de Lavras', 'Lavras/MG', null],
    'nacional' => ['Banco Central do Brasil', 'vagas em Brasília/DF e Curitiba/PR', ['uf' => null, 'nacional' => true]],
    'Pará não é a preposição "para"' => ['Agência para o Desenvolvimento', '', ['uf' => null, 'nacional' => true]],
    'capital no nome (Trensurb)' => ['Ministério das Cidades/Empresa de Trens Urbanos de Porto Alegre S/A', 'com sede em Porto Alegre, RS', ['uf' => 'RS', 'nacional' => false]],
    'capital de outro estado' => ['Ministério das Cidades/Companhia Brasileira de Trens Urbanos/Superintendência de Belo Horizonte', '', null],
]);

it('não corta o "S/A" do nome do órgão na hierarquia do DOU', function () {
    expect(App\Infrastructure\Sources\Adapters\DiarioOficialUniaoAdapter::orgaoDaCategoria('Ministério das Cidades/Empresa de Trens Urbanos de Porto Alegre S/A'))
        ->toBe('Empresa de Trens Urbanos de Porto Alegre S.A.');
});
