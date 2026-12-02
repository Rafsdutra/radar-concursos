<?php

declare(strict_types=1);

use App\Application\Concursos\StatusRefresher;
use App\Domain\Enums\ConcursoStatus;
use App\Models\Concurso;
use Carbon\CarbonImmutable;

beforeEach(function () {
    seedReferenceData();
    $this->refresh = fn() => app(StatusRefresher::class)->refresh(CarbonImmutable::parse('2026-12-02'));
});

it('avança o status pelas datas de inscrição', function () {
    $c = Concurso::factory()->create(['status' => ConcursoStatus::InscricoesAbertas, 'inscricao_inicio' => '2026-11-01', 'inscricao_fim' => '2026-11-30', 'data_prova' => null]);

    expect(($this->refresh)())->toBe(1)
        ->and($c->fresh()->status)->toBe(ConcursoStatus::InscricoesEncerradas);
});

it('passa para provas realizadas o concurso que só tem a data da prova, já passada', function () {
    // "Concurso Brusque SC: resultado final disponível!": sem datas de inscrição, prova em agosto.
    $antigo = Concurso::factory()->create(['status' => ConcursoStatus::EditalPublicado, 'inscricao_inicio' => null, 'inscricao_fim' => null, 'data_prova' => '2026-08-23']);
    // Prova ainda por vir: o status que a notícia deu fica.
    $marcada = Concurso::factory()->create(['status' => ConcursoStatus::InscricoesEncerradas, 'inscricao_inicio' => null, 'inscricao_fim' => null, 'data_prova' => '2026-12-06']);

    ($this->refresh)();

    expect($antigo->fresh()->status)->toBe(ConcursoStatus::ProvasRealizadas)
        ->and($marcada->fresh()->status)->toBe(ConcursoStatus::InscricoesEncerradas);
});
