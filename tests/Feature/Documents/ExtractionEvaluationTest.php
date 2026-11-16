<?php

declare(strict_types=1);

use App\Application\Contracts\EvaluationDataset;
use App\Application\Evaluation\EvaluateExtraction;
use App\Infrastructure\Evaluation\FixtureEvaluationDataset;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ExtractionSuggestion;

beforeEach(function () {
    seedReferenceData();
    $this->dir = sys_get_temp_dir() . '/eval-' . uniqid();
    mkdir("{$this->dir}/novo-xingu", recursive: true);
    file_put_contents("{$this->dir}/novo-xingu/edital.txt.gz", gzencode(fixtureContents('editais/objetiva_novo_xingu.txt')));
    file_put_contents("{$this->dir}/novo-xingu/caso.json", json_encode(['ia_meta' => ['input' => 'text', 'truncated' => true]]));
    app()->instance(EvaluationDataset::class, new FixtureEvaluationDataset($this->dir));
});

afterEach(function () {
    array_map('unlink', glob("{$this->dir}/novo-xingu/*") ?: []);
    rmdir("{$this->dir}/novo-xingu");
    rmdir($this->dir);
});

it('gera o rascunho do gabarito para conferência', function () {
    $this->artisan('llm:eval', ['--rascunho' => true])->expectsOutputToContain('novo-xingu:')->assertSuccessful();

    $draft = json_decode((string) file_get_contents("{$this->dir}/novo-xingu/esperado.rascunho.json"), true);
    expect($draft['cargos'])->not->toBeEmpty()
        ->and($draft['cargos'][0]['_fonte'])->toBe('só regras');
});

it('mede regras, IA e conciliado sem deixar rastro no banco', function () {
    $this->artisan('llm:eval', ['--rascunho' => true]);
    $draft = json_decode((string) file_get_contents("{$this->dir}/novo-xingu/esperado.rascunho.json"), true);
    $first = $draft['cargos'][0];
    // Gabarito: os cargos que as regras leram; a IA traz só o primeiro, com outro salário.
    file_put_contents("{$this->dir}/novo-xingu/esperado.json", json_encode(['cargos' => $draft['cargos']]));
    file_put_contents("{$this->dir}/novo-xingu/ia.json", json_encode([
        'cargos' => [['nome' => $first['nome'], 'vagas' => $first['vagas'], 'cadastro_reserva' => $first['cadastro_reserva'],
            'escolaridade' => $first['escolaridade'], 'salario_base_reais' => 1.00, 'jornada' => $first['jornada']]],
    ]));
    $before = [Concurso::query()->count(), Cargo::query()->count(), ExtractionSuggestion::query()->count()];

    $report = app(EvaluateExtraction::class)();
    $scores = $report->rows[0]->scores;

    expect(array_keys($scores))->toBe(['regras', 'ia', 'conciliado'])
        ->and($report->rows[0]->llmTruncated)->toBeTrue()
        ->and($scores['regras']->recall())->toBe(1.0)
        ->and($scores['ia']->found)->toBe(1)
        // A conciliação mantém a lista das regras e manda o salário divergente para a revisão.
        ->and($scores['conciliado']->recall())->toBe(1.0)
        ->and($scores['conciliado']->conflicts)->toBeGreaterThan(0)
        ->and([Concurso::query()->count(), Cargo::query()->count(), ExtractionSuggestion::query()->count()])->toBe($before)
        ->and($report->toMarkdown())->toContain('| Cargos encontrados |', 'novo-xingu ✂️');
});
