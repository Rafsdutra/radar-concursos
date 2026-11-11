<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Contracts\ConcursoSearch;
use App\Application\Contracts\InterestCriteriaRepository;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Application\Filtering\ManageFilterProfiles;
use App\Application\Filtering\ProfileNotFound;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\Formacao;
use App\Domain\Enums\SalarioCampo;
use App\Domain\Filtering\FilterCriteria;
use App\Http\Requests\FilterCriteriaRules;
use App\Models\FilterProfile;
use App\Models\Municipio;
use App\Models\Uf;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FilterProfileController extends Controller
{
    public function __construct(
        private readonly ConcursoSearch $search,
        private readonly ManageFilterProfiles $profiles,
        private readonly InterestCriteriaRepository $globalCriteria,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $profiles = $user->filterProfiles()->orderByDesc('is_default')->orderBy('nome')->get()
            ->map(fn(FilterProfile $p) => [
                'id' => $p->id,
                'nome' => $p->nome,
                'is_default' => $p->is_default,
                'notify' => $p->notify,
                'criteria' => FilterCriteriaRules::toForm($p->filter_criteria),
                'counts' => $this->counts($p->filter_criteria, $user->id),
            ]);

        $municipioIds = $profiles->pluck('criteria.municipios')->flatten()->unique()->values();

        return Inertia::render('FilterProfiles/Index', [
            'profiles' => $profiles,
            'defaults' => FilterCriteriaRules::toForm($this->globalCriteria->get()),
            'options' => self::criteriaOptions(),
            'municipios' => Municipio::query()->whereIn('ibge_id', $municipioIds)->get(['ibge_id', 'nome', 'uf']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(self::rules());

        try {
            $this->profiles->create(
                $this->user($request),
                $data['nome'],
                (bool) $data['notify'],
                (bool) $data['is_default'],
                FilterCriteriaRules::toCriteria($data['criteria']),
            );
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Perfil criado.');
    }

    public function update(Request $request, FilterProfile $profile): RedirectResponse
    {
        $data = $request->validate(self::rules());

        try {
            $this->profiles->update(
                $this->user($request),
                $profile,
                $data['nome'],
                (bool) $data['notify'],
                (bool) $data['is_default'],
                FilterCriteriaRules::toCriteria($data['criteria']),
            );
        } catch (ProfileNotFound) {
            abort(404);
        }

        return back()->with('success', 'Perfil salvo.');
    }

    public function destroy(Request $request, FilterProfile $profile): RedirectResponse
    {
        try {
            $this->profiles->delete($this->user($request), $profile);
        } catch (ProfileNotFound) {
            abort(404);
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Perfil excluído.');
    }

    /** Prévia: quantos concursos atuais casam com os critérios em edição. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(FilterCriteriaRules::rules());

        return response()->json($this->counts(FilterCriteriaRules::toCriteria($data['criteria']), $this->user($request)->id));
    }

    /** @return array{padrao: int, desconhecido: int} */
    private function counts(FilterCriteria $criteria, int $userId): array
    {
        return [
            'padrao' => $this->search->build(['tab' => ConcursoSearch::TAB_PADRAO], $criteria, $userId)->count(),
            'desconhecido' => $this->search->build(['tab' => ConcursoSearch::TAB_DESCONHECIDO], $criteria, $userId)->count(),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** @return array<string, mixed> */
    private static function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:80'],
            'notify' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            ...FilterCriteriaRules::rules(),
        ];
    }

    /** @return array<string, mixed> */
    public static function criteriaOptions(): array
    {
        return [
            'ufs' => Uf::query()->orderByDesc('monitorada')->orderBy('sigla')->get(['sigla', 'nome', 'monitorada']),
            'escolaridades' => Escolaridade::options(),
            'esferas' => Esfera::options(),
            'salario_campos' => SalarioCampo::options(),
            'faixa_modos' => FaixaSalarialModo::options(),
            'formacoes' => Formacao::options(),
        ];
    }
}
