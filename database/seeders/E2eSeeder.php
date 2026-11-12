<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Concursos\ConcursoClassifier;
use App\Application\Users\ProvisionUserDefaults;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\UserRole;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Dados determinísticos para os testes E2E (Playwright), num banco próprio (radar_e2e).
 * Credenciais só de teste (E2E_PASSWORD), nunca usadas fora desse banco.
 */
class E2eSeeder extends Seeder
{
    public function run(ProvisionUserDefaults $provision, ConcursoClassifier $classifier): void
    {
        $this->call([UfSeeder::class, BancaSeeder::class, SourceSeeder::class, SettingsSeeder::class]);

        $password = Hash::make((string) config('radar.e2e.password', 'e2e-senha-de-teste'));
        foreach ([
            ['E2E Usuário', 'e2e@radar.test', UserRole::User],
            ['E2E Admin', 'e2e-admin@radar.test', UserRole::Admin],
        ] as [$name, $email, $role]) {
            $user = User::query()->updateOrCreate(['email' => $email], [
                'name' => $name, 'password' => $password, 'role' => $role, 'email_verified_at' => now(),
            ]);
            $provision($user);
        }

        $today = now()->startOfDay();
        $make = function (string $orgao, string $uf, array $cargo, array $concurso = []) use ($classifier, $today): void {
            $o = Orgao::query()->firstOrCreate(
                ['nome_normalizado' => mb_strtolower($orgao), 'uf' => $uf, 'esfera' => 'municipal'],
                ['nome' => $orgao, 'poder' => 'executivo'],
            );
            $c = Concurso::query()->create([
                'orgao_id' => $o->id, 'uf' => $uf, 'esfera' => 'municipal', 'poder' => 'executivo',
                'status' => ConcursoStatus::InscricoesAbertas, 'tipo' => 'concurso_publico',
                'titulo' => "Concurso Público {$orgao}", 'numero_edital' => '01/' . $today->year, 'ano' => $today->year,
                'inscricao_inicio' => $today->subDays(3)->toDateString(), 'inscricao_fim' => $today->addDays(5)->toDateString(),
                'data_prova' => $today->addDays(20)->toDateString(),
                'fingerprint' => hash('sha256', $orgao), 'search_text' => '', 'first_seen_at' => now(), 'confianca' => 0.9,
                ...$concurso,
            ]);
            Cargo::query()->create(['concurso_id' => $c->id, 'vagas' => 2, 'salario_estimado' => false, ...$cargo]);
            $classifier->classify($c);
            $c->save();
        };

        $make('Prefeitura de Curitiba', 'PR', ['nome' => 'Analista de Sistemas', 'escolaridade' => Escolaridade::Superior, 'salario_base' => 700000, 'remuneracao_total' => 700000]);
        $make('Câmara de Joinville', 'SC', ['nome' => 'Analista Administrativo', 'escolaridade' => Escolaridade::Superior, 'salario_base' => 500000, 'remuneracao_total' => 500000], ['inscricao_fim' => $today->addDays(25)->toDateString()]);
        $make('Prefeitura de São Luís', 'MA', ['nome' => 'Técnico em Enfermagem', 'escolaridade' => Escolaridade::Tecnico, 'salario_base' => 300000, 'remuneracao_total' => 300000]);
        $make('Prefeitura de Pelotas', 'RS', ['nome' => 'Auxiliar de Serviços Gerais', 'escolaridade' => Escolaridade::Fundamental, 'salario_base' => 200000, 'remuneracao_total' => 200000]);
        $make('Prefeitura de Lages', 'SC', ['nome' => 'Analista Legislativo', 'escolaridade' => Escolaridade::Superior, 'salario_base' => null, 'remuneracao_total' => null]);
    }
}
