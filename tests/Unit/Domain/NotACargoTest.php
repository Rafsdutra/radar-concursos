<?php

declare(strict_types=1);

use App\Domain\Concursos\Cargos\NotACargo;

// Casos tirados da produção: o que as fontes listaram como cargo sem ser.
it('reconhece o que não é cargo', function (string $nome) {
    expect(NotACargo::matches($nome))->toBeTrue();
})->with([
    'taxa por nível' => 'R$ 100,00 para cargos de nível superior',
    'taxa com lista' => 'R$ 120,00 para nível superior, Professores não habilitados e estagiários',
    'só salário' => 'R$ 3.952',
    'seção requisitos' => 'Requisitos',
    'seção remuneração' => 'Remuneração',
    'etapa' => 'Prova objetiva',
    'prova de títulos' => 'Prova de títulos',
    'período' => 'Período de inscrições',
    'data da prova' => 'Data da prova',
    'resumo' => 'Resumo do edital',
    'escolaridade' => 'Escolaridade/pré-requisito',
    'nível sozinho' => 'Nível Superior',
    'nível com barra' => 'Nível Médio / Técnico',
    'nível letra' => 'Nível E',
    'nível completo' => 'Nível superior completo',
    'ensino' => 'Ensino Médio',
    'frase de total' => 'Total de 3.652 vagas em 2025',
    'frase sobre taxa' => 'Uma única taxa de inscrição para concorrer em vários órgãos',
    'frase de matéria' => 'Aprovado no concurso da PMSC, dedicava-se integralmente aos estudos',
    'requisito' => 'Experiência comprovada na respectiva área',
    'requisito com verbo' => 'Ter idade mínima de 18 anos',
    'item da prova de títulos' => 'Curso de BLS',
    'guia de estudo' => 'Por onde começar a estudar?',
    'perfil da banca' => 'Perfil da banca',
    'começa minúsculo' => 'semanal Básico Inicial horas',
    'etapa: avaliação' => 'Avaliação psicológica',
    'etapa: exame' => 'Exame médico admissional',
    'etapa: prova de disciplina' => 'Prova de Língua Portuguesa',
    'etapa: prova com autor' => 'Prova discursiva — Leonardo Murga',
    'etapa: data' => 'Data da prova objetiva',
    'etapa: teste' => 'Teste de aptidão física',
    'fórmula da nota' => 'PT = nota da Prova de Títulos',
    'fórmula da média' => 'MF = média do RF, aproximada a centésimos',
]);

it('deixa passar cargos de verdade, mesmo com essas palavras no nome', function (string $nome) {
    expect(NotACargo::matches($nome))->toBeFalse();
})->with([
    'Analista de Sistemas',
    'Estagiário Nível Superior',
    'Professor Nível II',
    'Operador de Nível I',
    'Técnico em Enfermagem',
    'Agente de Combate às Endemias',
    'Professor de Ensino Fundamental, Séries Iniciais, Habilitado',
    'Assistente Técnico em Saúde — Técnico de Enfermagem do Trabalho',
    'Atendente de Consultório Dentário',
    'Controlador de Materiais',
    'Psicólogo, jornada de 40 horas',
    'Vários cargos',
    'Agente de Controle Interno',
    'Examinador de Trânsito',
    'Avaliador Educacional',
]);

it('disciplina da prova só deixa de ser cargo sem vaga nem salário', function (string $nome) {
    expect(NotACargo::rejects($nome, false))->toBeTrue()
        // "Matemática" com 17 vagas é área de Professor.
        ->and(NotACargo::rejects($nome, true))->toBeFalse();
})->with(['Língua Portuguesa', 'Matemática', 'Conhecimentos Específicos', 'Noções de Direito Administrativo', 'Raciocínio Lógico', 'Legislação', 'Matemática e Raciocínio Lógico', 'Informática', 'Execução Penal']);

it('"Informática" sozinha é disciplina, mas o cargo da área passa', function () {
    expect(NotACargo::rejects('Técnico em Informática', false))->toBeFalse()
        ->and(NotACargo::rejects('Informática Educativa — Professor', false))->toBeFalse();
});

it('rejects() também recusa o que matches() recusa, com ou sem dados', function () {
    expect(NotACargo::rejects('Avaliação psicológica', true))->toBeTrue()
        ->and(NotACargo::rejects('Analista de Sistemas', false))->toBeFalse();
});
