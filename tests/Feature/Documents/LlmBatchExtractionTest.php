<?php

declare(strict_types=1);

use App\Application\Contracts\BatchStructuredExtractor;
use App\Application\Documents\BuildLlmRequest;
use App\Application\Documents\CollectLlmBatches;
use App\Application\Documents\LlmBatchItem;
use App\Application\Documents\LlmExtraction;
use App\Application\Documents\LlmRequest;
use App\Application\Documents\RecordLlmExtraction;
use App\Application\Documents\SubmitLlmBatch;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DataAuthority;
use App\Domain\Enums\DocumentType;
use App\Domain\Enums\Escolaridade;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use App\Models\Orgao;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;

beforeEach(function () {
    $this->seed([UfSeeder::class, SettingsSeeder::class]);
    config(['radar.llm.api_key' => 'sk-test']); // a IA só fica disponível com a chave configurada
    $o = Orgao::factory()->create(['nome' => 'Prefeitura de Canela', 'uf' => 'RS']);
    // Como ficou depois da leitura por regras: fim das inscrições e o salário do Fiscal vieram do edital.
    $this->concurso = Concurso::factory()->for($o)->create([
        'uf' => 'RS', 'status' => ConcursoStatus::InscricoesAbertas,
        'inscricao_inicio' => null, 'inscricao_fim' => '2026-11-30', 'data_prova' => null,
        'taxa_min_centavos' => null, 'taxa_max_centavos' => null, 'numero_edital' => null,
        'field_authority' => ['inscricao_fim' => DataAuthority::Edital->value],
    ]);
    $this->fiscal = Cargo::factory()->for($this->concurso)->create([
        'nome' => 'Fiscal de Tributos', 'escolaridade' => null, 'vagas' => 2, 'jornada' => '40h',
        'salario_base' => 450000, 'remuneracao_total' => null, 'salario_estimado' => false, 'salario_desconhecido' => false,
        'field_authority' => ['salario' => DataAuthority::Edital->value, 'vagas' => DataAuthority::Edital->value, 'jornada' => DataAuthority::Edital->value],
    ]);
    $this->doc = Document::query()->create([
        'concurso_id' => $this->concurso->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/canela.pdf',
        'texto' => 'Edital 01/2026 da Prefeitura de Canela...', 'mime' => 'application/pdf', 'size_bytes' => 1000, 'path' => 'raw/canela.pdf',
    ]);
});

/** @param  array<string, mixed>  $overrides */
function llmPayload(array $cargo = [], array $overrides = []): array
{
    return [
        'cargos' => [[
            'nome' => 'Fiscal de Tributos', 'vagas' => 2, 'cadastro_reserva' => false, 'escolaridade' => 'superior',
            'formacao' => null, 'salario_base_reais' => 4500.0, 'remuneracao_total_reais' => null, 'jornada' => '40 horas',
            ...$cargo,
        ]],
        'inscricao_inicio' => '2026-11-10', 'inscricao_fim' => '2026-11-30', 'data_prova' => '2027-01-17',
        'taxa_min_reais' => 90.0, 'taxa_max_reais' => 130.0, 'numero_edital' => '01/2026', 'observacoes' => null,
        ...$overrides,
    ];
}

function recordLlm(array $payload): ExtractionSuggestion
{
    return app(RecordLlmExtraction::class)(
        test()->doc,
        new LlmExtraction($payload, 'anthropic', 'claude-opus-5-5', 20000, 3000),
        ['input' => 'text'],
    );
}

it('aplica sozinho quando a IA só preenche lacunas e concorda com a leitura do edital', function () {
    $s = recordLlm(llmPayload());

    $c = $this->concurso->fresh();
    $fiscal = $this->fiscal->fresh();
    expect($s->status)->toBe('applied')
        ->and($s->auto_applied)->toBeTrue()
        ->and($s->conflicts)->toBeNull()
        ->and($c->inscricao_inicio->toDateString())->toBe('2026-11-10')
        ->and($c->data_prova->toDateString())->toBe('2027-01-17')
        ->and($c->taxa_max_centavos)->toBe(13000)
        ->and($c->numero_edital)->toBe('01/2026')
        ->and($fiscal->escolaridade)->toBe(Escolaridade::Superior) // estava vazio
        ->and($fiscal->salario_base)->toBe(450000)                 // concordou
        ->and($fiscal->jornada)->toBe('40h');                      // "40 horas" = "40h"
});

it('divergência com a leitura do edital vai para a revisão; o resto é aplicado', function () {
    $s = recordLlm(llmPayload(['salario_base_reais' => 4800.0, 'vagas' => 3]));

    expect($s->status)->toBe('pending')
        ->and($s->auto_applied)->toBeTrue()
        ->and(collect($s->conflicts)->pluck('campo')->sort()->values()->all())->toBe(['Salário', 'Vagas'])
        ->and(collect($s->conflicts)->firstWhere('campo', 'Salário'))->toMatchArray(['atual' => 'R$ 4.500,00', 'sugerido' => 'R$ 4.800,00'])
        ->and($this->fiscal->fresh()->salario_base)->toBe(450000) // conflito: mantém o edital até alguém decidir
        ->and($this->fiscal->fresh()->escolaridade)->toBe(Escolaridade::Superior)
        ->and($this->concurso->fresh()->data_prova->toDateString())->toBe('2027-01-17');

    // "Aplicar" na revisão usa a sugestão inteira
    $this->actingAs(App\Models\User::factory()->admin()->create())->post(route('admin.suggestions.apply', $s));
    expect($this->fiscal->fresh()->salario_base)->toBe(480000);
});

it('nunca mexe no que foi definido na revisão manual', function () {
    $this->fiscal->update(['field_authority' => ['salario' => DataAuthority::Manual->value]]);

    $s = recordLlm(llmPayload(['salario_base_reais' => 9999.0]));

    expect($s->status)->toBe('applied')
        ->and($s->conflicts)->toBeNull()
        ->and($this->fiscal->fresh()->salario_base)->toBe(450000);
});

it('sem cargos lidos pelas regras, o quadro inteiro vem da IA', function () {
    $this->fiscal->delete();
    Cargo::factory()->for($this->concurso)->create(['nome' => 'Vários cargos']);

    $s = recordLlm(llmPayload(overrides: ['cargos' => [
        ['nome' => 'Técnico em Enfermagem', 'vagas' => 4, 'cadastro_reserva' => true, 'escolaridade' => 'tecnico', 'formacao' => 'tecnico_enfermagem',
            'salario_base_reais' => 3100.0, 'remuneracao_total_reais' => null, 'jornada' => '40h'],
        ['nome' => 'Analista de Sistemas', 'vagas' => 1, 'cadastro_reserva' => false, 'escolaridade' => 'superior', 'formacao' => 'ti',
            'salario_base_reais' => 6200.0, 'remuneracao_total_reais' => null, 'jornada' => '40h'],
    ]]));

    $nomes = $this->concurso->cargos()->pluck('nome')->sort()->values()->all();
    expect($s->status)->toBe('applied')
        ->and($nomes)->toBe(['Analista de Sistemas', 'Técnico em Enfermagem'])
        ->and($this->concurso->cargos()->where('nome', 'Analista de Sistemas')->value('salario_base'))->toBe(620000);
});

it('cargo que só a IA encontrou, com outros já lidos, fica para a revisão', function () {
    $s = recordLlm(llmPayload(overrides: ['cargos' => [
        ['nome' => 'Fiscal de Tributos', 'vagas' => 2, 'cadastro_reserva' => false, 'escolaridade' => 'superior', 'formacao' => null,
            'salario_base_reais' => 4500.0, 'remuneracao_total_reais' => null, 'jornada' => '40h'],
        ['nome' => 'Motorista', 'vagas' => 3, 'cadastro_reserva' => false, 'escolaridade' => 'fundamental', 'formacao' => null,
            'salario_base_reais' => 2300.0, 'remuneracao_total_reais' => null, 'jornada' => '40h'],
    ]]));

    expect($s->status)->toBe('pending')
        ->and($s->conflicts)->toHaveCount(1)
        ->and($s->conflicts[0]['cargo'])->toBe('Motorista')
        ->and($this->concurso->cargos()->where('nome', 'Motorista')->exists())->toBeFalse();
});

it('lote: envia a fila, espera o resultado e aplica', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00'));
    $fake = new class implements BatchStructuredExtractor {
        /** @var list<list<LlmRequest>> */
        public array $submitted = [];

        /** @var list<LlmBatchItem>|null */
        public ?array $results = null;

        public function submit(array $requests): string
        {
            $this->submitted[] = $requests;

            return 'msgbatch_1';
        }

        public function collect(string $batchId): ?array
        {
            return $this->results;
        }
    };
    $this->app->instance(BatchStructuredExtractor::class, $fake);
    config(['radar.llm.enabled' => true, 'radar.llm.daily_limit' => 2]);

    $scanned = Document::query()->create([
        'concurso_id' => $this->concurso->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/scan.pdf',
        'texto' => '', 'mime' => 'application/pdf', 'size_bytes' => 5000, 'path' => 'raw/scan.pdf',
        'llm_status' => 'queued', 'llm_input' => 'pdf',
    ]);
    $this->doc->update(['llm_status' => 'queued', 'llm_input' => 'text']);
    $third = Document::query()->create([
        'concurso_id' => $this->concurso->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/c.pdf',
        'texto' => 'outro edital', 'llm_status' => 'queued', 'llm_input' => 'text',
    ]);

    $r = app(SubmitLlmBatch::class)();

    expect($r)->toMatchArray(['status' => 'submitted', 'submitted' => 2, 'batch' => 'msgbatch_1'])
        ->and(collect($fake->submitted[0])->map(fn(LlmRequest $q) => $q->input)->sort()->values()->all())->toBe(['pdf', 'text'])
        ->and($this->doc->fresh()->llm_status)->toBe('submitted')
        ->and($third->fresh()->llm_status)->toBe('queued')            // limite diário de 2
        ->and(app(SubmitLlmBatch::class)()['status'])->toBe('limit');

    // Lote ainda rodando
    expect(app(CollectLlmBatches::class)())->toMatchArray(['pending' => 1, 'done' => 0]);

    $fake->results = [
        new LlmBatchItem($this->doc->id, new LlmExtraction(llmPayload(), 'anthropic', 'claude-opus-5-5', 20000, 3000)),
        new LlmBatchItem($scanned->id, null, 'errored: overloaded_error'),
    ];
    expect(app(CollectLlmBatches::class)())->toMatchArray(['done' => 1, 'failed' => 1])
        ->and($this->doc->fresh()->llm_status)->toBe('done')
        ->and($scanned->fresh()->llm_status)->toBe('failed')
        ->and(ExtractionSuggestion::query()->where('document_id', $this->doc->id)->value('status'))->toBe('applied')
        ->and($this->concurso->fresh()->data_prova->toDateString())->toBe('2027-01-17');
});

it('lote: desligado não envia nada', function () {
    $this->doc->update(['llm_status' => 'queued', 'llm_input' => 'text']);
    $this->app->instance(BatchStructuredExtractor::class, Mockery::mock(BatchStructuredExtractor::class)->shouldNotReceive('submit')->getMock());
    config(['radar.llm.enabled' => false]);

    expect(app(SubmitLlmBatch::class)()['status'])->toBe('disabled')
        ->and($this->doc->fresh()->llm_status)->toBe('queued');
});

it('interruptor do admin: desligado não envia; a fila continua e sai quando religa', function () {
    $this->doc->update(['llm_status' => 'queued', 'llm_input' => 'text']);
    config(['radar.llm.enabled' => true, 'radar.llm.api_key' => 'sk-test']);
    $batches = Mockery::mock(BatchStructuredExtractor::class);
    $batches->shouldReceive('submit')->once()->andReturn('msgbatch_1');
    $this->app->instance(BatchStructuredExtractor::class, $batches);
    $admin = App\Models\User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.review.index'))
        ->assertInertia(fn(Inertia\Testing\AssertableInertia $p) => $p->where('llm.available', true)->where('llm.on', true)->where('llm.queued', 1));

    $this->actingAs($admin)->patch(route('admin.llm.toggle'), ['ligada' => false])->assertSessionHas('success');
    expect(app(SubmitLlmBatch::class)()['status'])->toBe('disabled')
        ->and($this->doc->fresh()->llm_status)->toBe('queued');

    $this->actingAs($admin)->patch(route('admin.llm.toggle'), ['ligada' => true]);
    expect(app(SubmitLlmBatch::class)()['status'])->toBe('submitted');

    $this->actingAs(App\Models\User::factory()->create())->patch(route('admin.llm.toggle'), ['ligada' => false])->assertForbidden();
});

it('interruptor indisponível sem a chave da API no servidor', function () {
    config(['radar.llm.enabled' => true, 'radar.llm.api_key' => '']);

    $this->actingAs(App\Models\User::factory()->admin()->create())->get(route('admin.review.index'))
        ->assertInertia(fn(Inertia\Testing\AssertableInertia $p) => $p->where('llm.available', false)->where('llm.on', false));
});

it('pedido: PDF quando marcado e dentro do limite; senão o texto', function () {
    $this->doc->update(['llm_input' => 'pdf']);
    $build = new BuildLlmRequest(maxInputChars: 10, pdfMaxBytes: 2000);

    expect($build($this->doc)->isPdf())->toBeTrue();

    $this->doc->update(['size_bytes' => 5000]); // grande demais para ir como PDF
    $req = $build($this->doc);
    expect($req->isPdf())->toBeFalse()
        ->and($req->truncated)->toBeTrue()
        ->and(mb_strlen((string) $req->text))->toBe(10);
});

it('backfill: editais de concursos ativos "a confirmar" entram na fila; sem cargos lidos vai o PDF', function () {
    $this->concurso->update(['has_a_confirmar' => true]);
    $semCargos = Concurso::factory()->for(Orgao::factory())->create(['uf' => 'RS', 'status' => ConcursoStatus::InscricoesAbertas, 'has_a_confirmar' => true]);
    Cargo::factory()->for($semCargos)->create(['nome' => 'Vários cargos']);
    $outro = Document::query()->create([
        'concurso_id' => $semCargos->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/x.pdf',
        'texto' => 'texto', 'path' => 'raw/x.pdf', 'mime' => 'application/pdf', 'size_bytes' => 10,
    ]);
    $confirmado = Concurso::factory()->for(Orgao::factory())->create(['uf' => 'RS', 'status' => ConcursoStatus::InscricoesAbertas, 'has_a_confirmar' => false]);
    $ok = Document::query()->create(['concurso_id' => $confirmado->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/ok.pdf', 'path' => 'raw/ok.pdf']);

    expect(app(App\Application\Documents\QueueLlmBackfill::class)())->toBe(2)
        ->and($this->doc->fresh()->llm_input)->toBe('text')
        ->and($outro->fresh()->llm_input)->toBe('pdf')
        ->and($ok->fresh()->llm_status)->toBeNull()
        ->and(app(App\Application\Documents\QueueLlmBackfill::class)())->toBe(0); // não enfileira de novo
});

/** @param  list<string>  $nomes */
function llmCargos(array $nomes): array
{
    return array_map(static fn(string $n) => [
        'nome' => $n, 'vagas' => 1, 'cadastro_reserva' => false, 'escolaridade' => 'superior', 'formacao' => null,
        'salario_base_reais' => 5000.0, 'remuneracao_total_reais' => null, 'jornada' => '40h',
    ], $nomes);
}

it('nome quebrado pelas regras casa com o da IA e adota o nome do edital', function () {
    $this->fiscal->update(['nome' => 'Desenvolvimento Sistemas']);

    $s = recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Técnico em Desenvolvimento de Sistemas'])]));

    $cargo = $this->fiscal->fresh();
    expect($s->conflicts)->not->toContain(fn($c) => $c['campo'] === 'Cargo não lido pelas regras')
        ->and($cargo->nome)->toBe('Técnico em Desenvolvimento de Sistemas')
        ->and($this->concurso->cargos()->count())->toBe(1);
});

it('salário: compara base com base e total com total; o total que faltava é preenchido', function () {
    // Médicos do Esteio: as regras leram o vencimento (R$ 4.500); a IA, vencimento e total com gratificação.
    $s = recordLlm(llmPayload(['salario_base_reais' => 4500.0, 'remuneracao_total_reais' => 7573.13]));
    $fiscal = $this->fiscal->fresh();

    expect(collect($s->conflicts)->where('campo', 'Salário'))->toBeEmpty()
        ->and($fiscal->salario_base)->toBe(450000)
        ->and($fiscal->remuneracao_total)->toBe(757313);

    // Vencimentos diferentes continuam sendo divergência, mesmo com total dos dois lados.
    $this->fiscal->update(['remuneracao_total' => 757313]);
    $s = recordLlm(llmPayload(['salario_base_reais' => 4800.0, 'remuneracao_total_reais' => 7573.13]));
    expect(collect($s->conflicts)->firstWhere('campo', 'Salário'))->toMatchArray(['atual' => 'R$ 4.500,00', 'sugerido' => 'R$ 4.800,00']);
});

it('cargo que só a IA leu entra quando o nome aparece no texto do edital', function () {
    $this->doc->update(['texto' => "Fiscal de Tributos  02  R$ 4.500,00\n14 Nutricionista   C.R.   Superior   20h   R$ 2.878,92"]);

    $s = recordLlm(llmPayload(overrides: ['cargos' => [...llmPayload()['cargos'], ...llmCargos(['Nutricionista', 'Astronauta'])]]));

    expect($this->concurso->cargos()->pluck('nome')->sort()->values()->all())->toBe(['Fiscal de Tributos', 'Nutricionista'])
        ->and(collect($s->conflicts)->where('campo', 'Cargo não lido pelas regras')->pluck('cargo')->all())->toBe(['Astronauta']);
});

it('lotações da IA substituem o cargo lido sem lotação; fragmentos das regras saem', function () {
    $this->fiscal->update(['nome' => 'Agente Comunitário de Saúde']);
    $fragmento = Cargo::factory()->for($this->concurso)->create(['nome' => 'de Votorantim']);
    $this->doc->update(['texto' => "Agente Comunitário\n de Saúde UBS  C.R.  Médio  40h  R$ 3.036,00\n Centro\n"
        . "Agente Comunitário\n de Saúde UBS  C.R.  Médio  40h  R$ 3.036,00\n Votorantim\n"]);

    $s = recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Agente Comunitário de Saúde UBS Centro', 'Agente Comunitário de Saúde UBS Votorantim'])]));

    expect($this->concurso->cargos()->pluck('nome')->sort()->values()->all())
        ->toBe(['Agente Comunitário de Saúde UBS Centro', 'Agente Comunitário de Saúde UBS Votorantim'])
        ->and(Cargo::query()->find($fragmento->id))->toBeNull()
        ->and(collect($s->conflicts)->where('campo', 'Cargo não lido pelas regras'))->toBeEmpty();
});

it('nome com sobra da linha vizinha adota o nome da IA', function () {
    $this->fiscal->update(['nome' => 'Galvani Agente de Combate às Endemias']);
    $this->doc->update(['texto' => "Agente Comunitário de Saúde UBS Galvani  C.R.\nAgente de Combate às Endemias  C.R."]);

    recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Agente de Combate às Endemias', 'Agente Comunitário de Saúde UBS Galvani'])]));

    expect($this->concurso->cargos()->pluck('nome')->sort()->values()->all())
        ->toBe(['Agente Comunitário de Saúde UBS Galvani', 'Agente de Combate às Endemias']);
});

it('cargo revisado à mão não sai como fragmento', function () {
    $this->fiscal->update(['nome' => 'Agente Comunitário de Saúde', 'field_authority' => ['vagas' => DataAuthority::Manual->value]]);
    $this->doc->update(['texto' => "Agente Comunitário de Saúde UBS Centro  C.R.\nAgente Comunitário de Saúde UBS Interior  C.R."]);

    recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Agente Comunitário de Saúde UBS Centro', 'Agente Comunitário de Saúde UBS Interior'])]));

    expect($this->concurso->cargos()->pluck('nome')->sort()->values()->all())
        ->toBe(['Agente Comunitário de Saúde', 'Agente Comunitário de Saúde UBS Centro', 'Agente Comunitário de Saúde UBS Interior']);
});

it('nome contido em mais de um cargo não casa (ambíguo)', function () {
    $this->fiscal->update(['nome' => 'Professor']);

    $s = recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Professor de Matemática', 'Professor de História'])]));

    expect($s->status)->toBe('pending')
        ->and(collect($s->conflicts)->where('campo', 'Cargo não lido pelas regras'))->toHaveCount(2)
        ->and($this->fiscal->fresh()->nome)->toBe('Professor');
});

it('regras com bem menos cargos que a IA: o quadro da IA prevalece e o cargo lido por engano sai', function () {
    $this->fiscal->update(['nome' => 'Graduação Aperfeiçoamento Especialização']);

    $s = recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Biologia', 'Física', 'Química', 'Matemática', 'História'])]));

    $nomes = $this->concurso->cargos()->pluck('nome')->sort()->values()->all();
    expect($s->status)->toBe('applied')
        ->and($nomes)->toBe(['Biologia', 'Física', 'História', 'Matemática', 'Química']);
});

it('nome com sobras do rodapé adota o nome da IA mesmo sendo mais curto', function () {
    $this->fiscal->update(['nome' => 'Psicólogo * LEI Nº 9.735, DE 28 DE DEZEMBRO DE 2022']);

    recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Psicólogo'])]));

    expect($this->fiscal->fresh()->nome)->toBe('Psicólogo');
});

it('nome igual ao da IA a menos da marca de nota perde a marca', function () {
    $this->fiscal->update(['nome' => 'Fiscal de Tributos*²']);

    recordLlm(llmPayload());

    expect($this->fiscal->fresh()->nome)->toBe('Fiscal de Tributos');
});

it('reaplica uma sugestão pendente com o resultado guardado, sem chamar a API', function () {
    $this->fiscal->update(['nome' => 'Graduação Aperfeiçoamento Especialização']);
    $cargos = llmCargos(['Biologia', 'Física', 'Química', 'Matemática']);
    // Sugestão gravada antes das regras novas: ficou pendente com o quadro inteiro como divergência.
    $s = ExtractionSuggestion::query()->create([
        'concurso_id' => $this->concurso->id, 'document_id' => $this->doc->id, 'provider' => 'anthropic', 'model' => 'claude-opus-5-5',
        'payload' => [...llmPayload(overrides: ['cargos' => $cargos]), '_meta' => ['input' => 'text']],
        'status' => 'pending', 'auto_applied' => true, 'conflicts' => [['campo' => 'Cargo não lido pelas regras']],
    ]);

    $this->artisan('llm:reapply')->expectsOutput("Sugestão {$s->id}: applied")->assertSuccessful();

    expect($s->fresh()->status)->toBe('applied')
        ->and($s->fresh()->conflicts)->toBeNull()
        ->and($this->concurso->cargos()->pluck('nome')->sort()->values()->all())->toBe(['Biologia', 'Física', 'Matemática', 'Química']);
});

it('cargo da revisão manual nunca é removido nem renomeado', function () {
    $this->fiscal->update(['nome' => 'Graduação Aperfeiçoamento Especialização', 'field_authority' => ['vagas' => DataAuthority::Manual->value]]);

    recordLlm(llmPayload(overrides: ['cargos' => llmCargos(['Biologia', 'Física', 'Química', 'Matemática'])]));

    expect($this->fiscal->fresh()?->nome)->toBe('Graduação Aperfeiçoamento Especialização')
        ->and($this->concurso->cargos()->count())->toBe(5);
});

it('backfill e lote priorizam inscrições abertas com prazo mais curto; provas feitas ficam por último', function () {
    $this->concurso->update(['has_a_confirmar' => true, 'status' => ConcursoStatus::ProvasRealizadas]);
    $aberto = Concurso::factory()->for(Orgao::factory())->create([
        'uf' => 'RS', 'status' => ConcursoStatus::InscricoesAbertas, 'has_a_confirmar' => true, 'inscricao_fim' => '2026-12-01',
    ]);
    $docAberto = Document::query()->create([
        'concurso_id' => $aberto->id, 'tipo' => DocumentType::Edital, 'url' => 'https://editais.test/aberto.pdf',
        'texto' => 'edital aberto', 'path' => 'raw/aberto.pdf',
    ]);

    expect(app(App\Application\Documents\QueueLlmBackfill::class)(1))->toBe(1)
        ->and($docAberto->fresh()->llm_status)->toBe('queued')
        ->and($this->doc->fresh()->llm_status)->toBeNull();

    // Envio: com limite de 1 por lote, vai o do concurso aberto, mesmo com id maior.
    $this->doc->update(['llm_status' => 'queued', 'llm_input' => 'text']);
    $fake = new class implements BatchStructuredExtractor {
        public array $ids = [];

        public function submit(array $requests): string
        {
            $this->ids = array_map(fn(LlmRequest $r) => $r->documentId, $requests);

            return 'msgbatch_x';
        }

        public function collect(string $batchId): ?array
        {
            return null;
        }
    };
    $this->app->instance(BatchStructuredExtractor::class, $fake);
    config(['radar.llm.enabled' => true, 'radar.llm.batch_size' => 1]);
    app(SubmitLlmBatch::class)();

    expect($fake->ids)->toBe([$docAberto->id]);
});
