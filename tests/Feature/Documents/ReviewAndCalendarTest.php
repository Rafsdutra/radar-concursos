<?php

declare(strict_types=1);

use App\Application\Collection\CheckSourceHealth;
use App\Application\Concursos\ConcursoClassifier;
use App\Application\Contracts\AlertSender;
use App\Application\Contracts\StructuredExtractor;
use App\Application\Documents\BuildLlmRequest;
use App\Application\Documents\ExtractWithLlm;
use App\Application\Documents\LlmExtraction;
use App\Application\Documents\LlmRequest;
use App\Application\Documents\RecordLlmExtraction;
use App\Application\Users\ProvisionUserDefaults;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DocumentType;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\StatusPessoal;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use App\Models\Orgao;
use App\Models\User;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeAlertSender;

beforeEach(function () {
    $this->seed([UfSeeder::class, SettingsSeeder::class]);
    $this->admin = User::factory()->admin()->create();
    app(ProvisionUserDefaults::class)($this->admin);

    $o = Orgao::factory()->create(['nome' => 'Prefeitura de Esteio', 'uf' => 'RS']);
    $this->concurso = Concurso::factory()->for($o)->create([
        'uf' => 'RS', 'status' => ConcursoStatus::InscricoesAbertas,
        'inscricao_inicio' => '2026-11-03', 'inscricao_fim' => '2026-11-20', 'data_prova' => '2026-12-13',
    ]);
    $this->cargo = Cargo::factory()->for($this->concurso)->create([
        'nome' => 'Analista Legislativo', 'escolaridade' => Escolaridade::Superior,
        'salario_base' => null, 'remuneracao_total' => null, 'salario_estimado' => false,
    ]);
    app(ConcursoClassifier::class)->classify($this->concurso);
    $this->concurso->save();
});

function reviewPayload(array $cargo = [], array $extra = []): array
{
    return [
        'inscricao_inicio' => '2026-11-03', 'inscricao_fim' => '2026-11-25', 'data_prova' => '2026-12-13',
        'numero_edital' => '02/2026', 'vagas_total' => 3, 'mark_reviewed' => true,
        'cargos' => [[
            'id' => test()->cargo->id, 'nome' => 'Analista Legislativo', 'escolaridade' => 'superior', 'formacao' => 'qualquer_area',
            'vagas' => 3, 'cadastro_reserva' => false, 'salario_base' => 5200, 'remuneracao_total' => null, 'jornada' => '40h', 'remove' => false,
            ...$cargo,
        ]],
        ...$extra,
    ];
}

it('mostra a fila de revisão só para admin', function () {
    expect($this->concurso->fresh()->needs_review)->toBeTrue();

    $this->actingAs($this->admin)->get(route('admin.review.index'))
        ->assertInertia(fn(Assert $p) => $p->component('Admin/Review/Index')->where('concursos.data.0.id', $this->concurso->id));
    $this->actingAs(User::factory()->create())->get(route('admin.review.index'))->assertForbidden();
});

it('a revisão manual corrige, tira da fila e não é sobrescrita por coletas', function () {
    $this->actingAs($this->admin)->put(route('admin.review.update', $this->concurso), reviewPayload())
        ->assertRedirect(route('admin.review.index'))->assertSessionHasNoErrors();

    $c = $this->concurso->fresh(['cargos']);
    expect($c->needs_review)->toBeFalse()
        ->and($c->reviewed_by)->toBe($this->admin->id)
        ->and($c->inscricao_fim?->toDateString())->toBe('2026-11-25')
        ->and($c->cargos->first()->salario_base)->toBe(520000)
        ->and($c->matches_filter)->toBeTrue(); // R$ 5.200 ≥ mínimo

    // Edital (autoridade menor que a manual) não sobrescreve.
    $raw = new App\Application\Collection\DTO\RawConcurso(
        url: 'https://editais.test/x.pdf',
        titulo: $c->titulo,
        orgaoNome: 'Prefeitura de Esteio',
        uf: 'RS',
        inscricaoFim: CarbonImmutable::parse('2026-11-30'),
        cargos: [new App\Application\Collection\DTO\RawCargo('Analista Legislativo', salario: new App\Domain\Normalization\SalaryInfo(base: 300000))],
    );
    app(App\Application\Collection\ProcessCollectedConcurso::class)->process($raw, makeSource('X'), authority: App\Domain\Enums\DataAuthority::Edital, target: $c);

    $c->refresh()->load('cargos');
    expect($c->inscricao_fim?->toDateString())->toBe('2026-11-25')
        ->and($c->cargos->firstWhere('nome', 'Analista Legislativo')->salario_base)->toBe(520000);
});

it('não deixa o concurso sem cargos', function () {
    $this->actingAs($this->admin)->from(route('admin.review.show', $this->concurso))
        ->put(route('admin.review.update', $this->concurso), reviewPayload(['remove' => true]))
        ->assertSessionHas('error');
});

it('aplica uma sugestão do LLM com autoridade de edital', function () {
    $s = ExtractionSuggestion::query()->create([
        'concurso_id' => $this->concurso->id, 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'status' => 'pending',
        'payload' => ['cargos' => [['nome' => 'Analista Legislativo', 'vagas' => 2, 'cadastro_reserva' => true, 'escolaridade' => 'superior',
            'formacao' => 'qualquer_area', 'salario_base_reais' => 6100.5, 'remuneracao_total_reais' => null, 'jornada' => '40h']],
            'inscricao_inicio' => null, 'inscricao_fim' => null, 'data_prova' => null, 'taxa_min_reais' => null, 'taxa_max_reais' => null,
            'numero_edital' => null, 'observacoes' => null],
    ]);

    $this->actingAs($this->admin)->post(route('admin.suggestions.apply', $s))->assertSessionHas('success');

    expect($s->fresh()->status)->toBe('applied')
        ->and($this->cargo->fresh()->salario_base)->toBe(610050)
        ->and($this->cargo->fresh()->vagas)->toBe(2);
});

it('LLM na hora: só roda habilitado, respeita o limite diário e vira sugestão', function () {
    $doc = Document::query()->create(['concurso_id' => $this->concurso->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/a.pdf', 'texto' => str_repeat('edital ', 50)]);
    $fake = new class implements StructuredExtractor {
        public int $calls = 0;

        public function extract(LlmRequest $request): ?LlmExtraction
        {
            $this->calls++;

            return new LlmExtraction(['cargos' => [['nome' => 'Analista']]], 'anthropic', 'claude-opus-5-5', 1000, 200);
        }
    };
    $make = fn(bool $enabled, int $limit = 5) => new ExtractWithLlm(
        $fake,
        app(App\Application\Contracts\LlmQueue::class),
        new BuildLlmRequest(maxInputChars: 100),
        app(RecordLlmExtraction::class),
        app(Psr\Clock\ClockInterface::class),
        app(Psr\Log\LoggerInterface::class),
        $enabled,
        $limit,
    );

    expect($make(false)($doc))->toBe('disabled')
        ->and($make(true)($doc))->toBe('created')
        ->and($make(true)($doc))->toBe('skipped'); // já tem sugestão

    $doc2 = Document::query()->create(['concurso_id' => $this->concurso->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/b.pdf', 'texto' => 'x']);
    expect($make(true, 1)($doc2))->toBe('limit')
        ->and($fake->calls)->toBe(1);

    $s = ExtractionSuggestion::query()->firstOrFail();
    expect($s->payload['_meta']['truncated'])->toBeTrue() // texto maior que o limite de 100 caracteres
        ->and($s->input_tokens)->toBe(1000)
        ->and($s->status)->toBe('applied') // "Analista" casa com "Analista Legislativo" (nome contido, sem ambiguidade)
        ->and($this->cargo->fresh()->nome)->toBe('Analista Legislativo'); // nome mais curto da IA não substitui
});

it('calendário: eventos do mês por escopo e .ics do concurso', function () {
    $user = User::factory()->create();
    app(ProvisionUserDefaults::class)($user);
    $this->travelTo(CarbonImmutable::parse('2026-11-11'));

    $this->actingAs($user)->get(route('calendar.index', ['mes' => '2026-11', 'escopo' => 'compativeis']))
        ->assertInertia(fn(Assert $p) => $p->component('Calendar/Index')->has('events', 0)); // salário desconhecido: não é compatível

    UserConcurso::query()->create(['user_id' => $user->id, 'concurso_id' => $this->concurso->id, 'favorito' => true, 'status_pessoal' => StatusPessoal::Inscrito]);
    $this->actingAs($user)->get(route('calendar.index', ['mes' => '2026-11', 'escopo' => 'favoritos']))
        ->assertInertia(fn(Assert $p) => $p->has('events', 2)
            ->where('events.0.kind', 'inscricao_inicio')->where('events.1.date', '2026-11-20'));
    $this->actingAs($user)->get(route('calendar.index', ['mes' => '2026-12', 'escopo' => 'inscritos']))
        ->assertInertia(fn(Assert $p) => $p->has('events', 1)->where('events.0.kind', 'prova'));

    $ics = $this->actingAs($user)->get(route('concursos.ics', $this->concurso))->assertOk();
    expect($ics->headers->get('Content-Type'))->toContain('text/calendar')
        ->and($ics->getContent())->toContain('BEGIN:VCALENDAR')
        ->toContain('DTSTART;VALUE=DATE:20261213')
        ->toContain('SUMMARY:Prova: Prefeitura de Esteio');
});

it('health check avisa o admin uma vez por episódio de fonte sem sucesso', function () {
    $sender = new FakeAlertSender();
    $this->app->instance(AlertSender::class, $sender);
    $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00'));
    $source = makeSource(App\Infrastructure\Sources\Adapters\Aggregators\PciConcursosAdapter::class, [
        'nome' => 'PCI', 'ativa' => true, 'last_run_at' => now()->subHour(), 'last_success_at' => now()->subHours(30),
    ]);
    makeSource(App\Infrastructure\Sources\Adapters\Aggregators\ConcursosNoBrasilAdapter::class, [
        'slug' => 'ok', 'ativa' => true, 'last_run_at' => now()->subHour(), 'last_success_at' => now()->subHours(2),
    ]);

    expect(app(CheckSourceHealth::class)())->toBe([$source->slug]);
    app(CheckSourceHealth::class)();

    expect($sender->sentTo($this->admin))->toBe(['falha_fonte@database', 'falha_fonte@mail'])
        ->and($sender->sent[0]['message']->title)->toBe('Fonte sem sucesso há 30 h: PCI');
});
