<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Application\Concursos\CargoNameVerdict;
use App\Application\Concursos\ReviewCargoNames;
use App\Application\Contracts\CargoNameJudge;
use App\Domain\Enums\DataAuthority;
use App\Models\Cargo;
use App\Models\Concurso;

/** IA de mentira: responde com os nomes dados e guarda o que recebeu. */
final class FakeCargoNameJudge implements CargoNameJudge
{
    /** @var list<array{concurso: string, todos: list<string>, emDuvida: list<string>}> */
    public array $calls = [];

    /** @param  list<string>  $resposta */
    public function __construct(public array $resposta = []) {}

    public function judge(string $concurso, array $todos, array $emDuvida): ?CargoNameVerdict
    {
        $this->calls[] = ['concurso' => $concurso, 'todos' => $todos, 'emDuvida' => $emDuvida];

        return new CargoNameVerdict($this->resposta, 'modelo-teste', 100, 10);
    }
}

beforeEach(function () {
    seedReferenceData();
    config(['radar.llm.enabled' => true, 'radar.llm.api_key' => 'sk-test']);
    $this->concurso = Concurso::factory()->create(['titulo' => 'Concurso GCM Balneário Camboriú']);
    $semDados = ['vagas' => null, 'salario_base' => null, 'remuneracao_total' => null];
    Cargo::factory()->for($this->concurso)->create(['nome' => 'Guarda Municipal', 'vagas' => 90]);
    Cargo::factory()->for($this->concurso)->create(['nome' => 'Atenção e vigilância', ...$semDados]);
    Cargo::factory()->for($this->concurso)->create(['nome' => 'Analista de Sistemas', ...$semDados]);
    Cargo::factory()->for($this->concurso)->create(['nome' => 'Iniciativa e flexibilidade de conduta', ...$semDados, 'field_authority' => ['nome' => DataAuthority::Manual->value]]);
});

function reviewWith(FakeCargoNameJudge $judge): ReviewCargoNames
{
    app()->instance(CargoNameJudge::class, $judge);

    return app(ReviewCargoNames::class);
}

it('manda à IA só o que as regras não confirmam e remove só esses nomes', function () {
    // A IA também aponta "Analista de Sistemas", que não estava em dúvida: fica.
    $judge = new FakeCargoNameJudge(['Atenção e vigilância', 'Analista de Sistemas']);

    $result = reviewWith($judge)(10);

    expect($judge->calls)->toHaveCount(1)
        ->and($judge->calls[0]['emDuvida'])->toBe(['Atenção e vigilância'])
        ->and($judge->calls[0]['todos'])->toContain('Guarda Municipal', 'Iniciativa e flexibilidade de conduta')
        ->and($result['removed'])->toBe([['concurso_id' => $this->concurso->id, 'nome' => 'Atenção e vigilância']]);

    $this->concurso->refresh();
    expect($this->concurso->cargos()->pluck('nome')->sort()->values()->all())
        ->toBe(['Analista de Sistemas', 'Guarda Municipal', 'Iniciativa e flexibilidade de conduta'])
        ->and($this->concurso->cargos_rejeitados)->toBe(['atencao e vigilancia'])
        ->and($this->concurso->cargos_verificados_hash)->not->toBeNull();
});

it('não pergunta de novo enquanto a lista de cargos não muda', function () {
    $judge = new FakeCargoNameJudge();
    reviewWith($judge)(10);
    reviewWith($judge)(10);
    expect($judge->calls)->toHaveCount(1);

    Cargo::factory()->for($this->concurso)->create(['nome' => 'Doador de sangue', 'vagas' => null, 'salario_base' => null, 'remuneracao_total' => null]);
    reviewWith($judge)(10);
    expect($judge->calls)->toHaveCount(2);
});

it('a coleta não traz de volta o nome que a IA recusou', function () {
    reviewWith(new FakeCargoNameJudge(['Atenção e vigilância']))(10);

    $raw = new RawConcurso(
        url: 'https://blog.test/gcm',
        titulo: 'Concurso GCM',
        orgaoNome: 'Prefeitura',
        cargos: [new RawCargo('Guarda Municipal', vagas: 90), new RawCargo('Atenção e vigilância')],
    );
    app(CargoSynchronizer::class)->sync($this->concurso->fresh(), $raw);

    expect($this->concurso->cargos()->where('nome', 'Atenção e vigilância')->exists())->toBeFalse();
});

it('com --dry-run lista sem remover nem marcar como verificado', function () {
    app()->instance(CargoNameJudge::class, new FakeCargoNameJudge(['Atenção e vigilância']));

    $this->artisan('cargos:review-names --dry-run')
        ->expectsOutputToContain('Atenção e vigilância')
        ->expectsOutputToContain('seriam removidos')
        ->assertSuccessful();

    expect($this->concurso->cargos()->count())->toBe(4)
        ->and($this->concurso->fresh()->cargos_verificados_hash)->toBeNull();
});

it('com a IA desligada não chama a API', function () {
    config(['radar.llm.enabled' => false]);
    $judge = new FakeCargoNameJudge(['Atenção e vigilância']);

    expect(reviewWith($judge)(10)['status'])->toBe('disabled')
        ->and($judge->calls)->toBe([]);
});
