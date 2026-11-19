<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Filtering\FilterFacts;
use App\Domain\Enums\StatusPessoal;
use App\Domain\Filtering\CargoFilter;
use App\Domain\Filtering\FilterResult;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\FilterProfile;
use App\Models\User;
use App\Models\UserConcurso;
use Illuminate\Support\Collection;

/**
 * Quem tem interesse num concurso: usuários com algum perfil (alerta ligado) em que ao menos
 * um cargo passa no filtro, ou fica "a confirmar" (nada reprova, mas falta salário ou formação;
 * o filtro só devolve isso com "incluir a confirmar" ligado no perfil), e quem o favoritou.
 * Quem o descartou fica de fora.
 */
final readonly class AlertAudience
{
    public function __construct(private CargoFilter $filter) {}

    /**
     * @param  Collection<int, User>  $users  com filterProfiles carregados
     * @return list<array{user: User, matches: bool, aConfirmar: bool, favorito: bool, cargos: list<Cargo>}>
     *     `cargos`: os que passam; sem nenhum, os que estão a confirmar
     */
    public function for(Concurso $concurso, Collection $users): array
    {
        $tracking = UserConcurso::query()->where('concurso_id', $concurso->id)->get()->keyBy('user_id');
        $concursoFacts = FilterFacts::concurso($concurso);

        $audience = [];
        foreach ($users as $user) {
            /** @var UserConcurso|null $t */
            $t = $tracking->get($user->id);
            if ($t?->status_pessoal === StatusPessoal::Descartado) {
                continue;
            }

            $cargos = [];
            $aConfirmar = [];
            foreach ($user->filterProfiles as $profile) {
                /** @var FilterProfile $profile */
                if (! $profile->notify) {
                    continue;
                }
                $criteria = $profile->filter_criteria;
                foreach ($concurso->cargos as $cargo) {
                    $facts = FilterFacts::cargo($cargo);
                    $result = $this->filter->evaluate($facts, $concursoFacts, $criteria);
                    if ($result === FilterResult::Match) {
                        $cargos[$cargo->id] = $cargo;
                    } elseif ($result === FilterResult::AConfirmar && CargoFilter::alertaAConfirmar($facts, $criteria)) {
                        $aConfirmar[$cargo->id] = $cargo;
                    }
                }
            }

            $matches = $cargos !== [];
            $audience[] = [
                'user' => $user,
                'matches' => $matches,
                'aConfirmar' => ! $matches && $aConfirmar !== [],
                'favorito' => (bool) $t?->favorito,
                'cargos' => self::sortByPriority(array_values($matches ? $cargos : $aConfirmar)),
            ];
        }

        return $audience;
    }

    /**
     * Prioritários (TI, Técnico em Enfermagem) primeiro, depois maior salário.
     *
     * @param  list<Cargo>  $cargos
     * @return list<Cargo>
     */
    private static function sortByPriority(array $cargos): array
    {
        usort($cargos, static fn(Cargo $a, Cargo $b) => [(int) ($b->is_ti || $b->is_tec_enfermagem), (int) $b->remuneracao_total]
            <=> [(int) ($a->is_ti || $a->is_tec_enfermagem), (int) $a->remuneracao_total]);

        return $cargos;
    }
}
