<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Contracts\ConcursoSearch;
use App\Application\Filtering\CriteriaResolver;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\StatusPessoal;
use App\Http\Presenters\ConcursoPresenter;
use App\Http\Requests\ConcursoIndexRequest;
use App\Models\Banca;
use App\Models\Concurso;
use App\Models\FilterProfile;
use App\Models\Municipio;
use App\Models\Uf;
use App\Models\User;
use App\Models\UserConcurso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConcursoController extends Controller
{
    public function __construct(
        private readonly ConcursoSearch $query,
        private readonly CriteriaResolver $criteria,
        private readonly ConcursoPresenter $presenter,
    ) {}

    public function index(ConcursoIndexRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $tab = (string) ($filters['tab'] ?? ConcursoSearch::TAB_PADRAO);
        ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve($user, isset($filters['perfil']) ? (int) $filters['perfil'] : null);

        $page = $this->query->build($filters, $criteria, $user->id)
            ->with(['orgao:id,nome', 'municipio:ibge_id,nome', 'banca:id,nome,sigla', 'cargos'])
            ->paginate(20)
            ->withQueryString();

        $trackings = UserConcurso::query()
            ->where('user_id', $user->id)
            ->whereIn('concurso_id', $page->getCollection()->pluck('id'))
            ->get()->keyBy('concurso_id');

        $counts = [];
        foreach ([ConcursoSearch::TAB_PADRAO, ConcursoSearch::TAB_DESCONHECIDO, ConcursoSearch::TAB_TODOS] as $t) {
            $counts[$t] = $t === $tab ? $page->total() : $this->query->build([...$filters, 'tab' => $t], $criteria, $user->id)->count();
        }

        return Inertia::render('Concursos/Index', [
            'concursos' => $page->through(fn(Concurso $c) => $this->presenter->card($c, $criteria, $trackings->get($c->id))),
            'filters' => [...$filters, 'tab' => $tab],
            'counts' => $counts,
            'profile' => $profile === null ? null : ['id' => $profile->id, 'nome' => $profile->nome],
            'options' => $this->options($user, isset($filters['municipio']) ? (int) $filters['municipio'] : null),
        ]);
    }

    public function show(Request $request, Concurso $concurso): Response
    {
        /** @var User $user */
        $user = $request->user();
        ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve($user, $request->integer('perfil') ?: null);

        $concurso->load([
            'orgao', 'municipio', 'banca', 'cargos', 'documents',
            'events.source:id,nome', 'concursoSources.source:id,nome',
        ]);
        $tracking = UserConcurso::query()->where('user_id', $user->id)->where('concurso_id', $concurso->id)->first();

        return Inertia::render('Concursos/Show', [
            'concurso' => $this->presenter->detail($concurso, $criteria, $tracking),
            'profile' => $profile === null ? null : ['id' => $profile->id, 'nome' => $profile->nome],
            'statusPessoalOptions' => StatusPessoal::options(),
        ]);
    }

    /** @return array<string, mixed> */
    private function options(User $user, ?int $municipioId): array
    {
        return [
            'ufs' => Uf::query()->orderByDesc('monitorada')->orderBy('sigla')->get(['sigla', 'nome', 'monitorada']),
            'esferas' => Esfera::options(),
            'escolaridades' => array_values(array_filter(Escolaridade::options(), static fn($o) => $o['value'] !== Escolaridade::Tecnico->value)),
            'status' => [
                ['value' => 'ativos', 'label' => 'Em andamento'],
                ...ConcursoStatus::options(),
                ['value' => 'todos', 'label' => 'Todos'],
            ],
            'bancas' => Banca::query()->where('ativa', true)->orderBy('nome')->get(['id', 'nome', 'sigla']),
            'profiles' => $user->filterProfiles()->orderByDesc('is_default')->orderBy('nome')->get(['id', 'nome', 'is_default'])
                ->map(fn(FilterProfile $p) => ['id' => $p->id, 'nome' => $p->nome, 'is_default' => $p->is_default]),
            'municipio' => $municipioId === null ? null : Municipio::query()->find($municipioId, ['ibge_id', 'nome', 'uf']),
        ];
    }
}
