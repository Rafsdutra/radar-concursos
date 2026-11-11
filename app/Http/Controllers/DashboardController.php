<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Contracts\ConcursoSearch;
use App\Application\Filtering\CriteriaResolver;
use App\Domain\Enums\ConcursoStatus;
use App\Http\Presenters\ConcursoPresenter;
use App\Models\Concurso;
use App\Models\Uf;
use App\Models\User;
use App\Models\UserConcurso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Início: números do perfil padrão do usuário, prazos da semana, favoritos e mapa por UF.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly ConcursoSearch $query,
        private readonly CriteriaResolver $criteria,
        private readonly ConcursoPresenter $presenter,
    ) {}

    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve($user);

        $base = fn(array $filters = []): Builder => $this->query->build(['tab' => ConcursoSearch::TAB_PADRAO, ...$filters], $criteria, $user->id);

        $prazos = $base(['prazo' => 7])
            ->reorder()->orderBy('inscricao_fim')
            ->with(['orgao:id,nome', 'municipio:ibge_id,nome', 'banca:id,nome,sigla', 'cargos'])
            ->limit(5)->get();

        $favoritos = Concurso::query()
            ->whereIn('id', UserConcurso::query()->where('user_id', $user->id)->where('favorito', true)->select('concurso_id'))
            ->orderByRaw('inscricao_fim asc nulls last')
            ->with(['orgao:id,nome', 'municipio:ibge_id,nome', 'banca:id,nome,sigla', 'cargos'])
            ->limit(5)->get();
        $trackings = UserConcurso::query()->where('user_id', $user->id)
            ->whereIn('concurso_id', $prazos->pluck('id')->merge($favoritos->pluck('id')))
            ->get()->keyBy('concurso_id');

        $porUf = $this->query->countByUf(['tab' => ConcursoSearch::TAB_PADRAO], $criteria, $user->id);

        $card = fn(Concurso $c) => $this->presenter->card($c, $criteria, $trackings->get($c->id));

        return Inertia::render('Dashboard', [
            'profile' => $profile === null ? null : ['id' => $profile->id, 'nome' => $profile->nome],
            'stats' => [
                'novos_24h' => $base()->where('first_seen_at', '>=', now()->subDay())->count(),
                'novos_7d' => $base()->where('first_seen_at', '>=', now()->subDays(7))->count(),
                'inscricoes_abertas' => $base(['status' => [ConcursoStatus::InscricoesAbertas->value]])->count(),
                'prazos_semana' => $base(['prazo' => 7])->count(),
                'a_confirmar' => $this->query->build(['tab' => ConcursoSearch::TAB_DESCONHECIDO], $criteria, $user->id)->count(),
                'favoritos' => UserConcurso::query()->where('user_id', $user->id)->where('favorito', true)->count(),
            ],
            'prazos' => $prazos->map($card)->values(),
            'favoritos' => $favoritos->map($card)->values(),
            'porUf' => Uf::query()->where('monitorada', true)->orderBy('sigla')->pluck('sigla')
                ->map(fn(string $uf) => ['uf' => $uf, 'total' => (int) ($porUf[$uf] ?? 0)])
                ->push(['uf' => 'BR', 'total' => (int) ($porUf[''] ?? 0)])
                ->values(),
        ]);
    }
}
