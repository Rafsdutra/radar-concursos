<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Calendar\CalendarEvent;
use App\Application\Calendar\CalendarQuery;
use App\Http\Presenters\CalendarPresenter;
use App\Http\Presenters\FilterCriteriaPresenter;
use App\Http\Requests\CalendarRequest;
use App\Models\Concurso;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Psr\Clock\ClockInterface;

/** Calendário de inscrições e provas, e o .ics de um concurso para a agenda do celular. */
class CalendarController extends Controller
{
    public function __construct(
        private readonly CalendarPresenter $presenter,
        private readonly ClockInterface $clock,
    ) {}

    public function index(
        CalendarRequest $request,
        #[CurrentUser]
        User $user,
        CalendarQuery $calendar,
        FilterCriteriaPresenter $profiles,
    ): Response {
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $month = $request->month($today);
        ['events' => $events, 'profile' => $profile] = $calendar->month($user, $month, $request->scope(), $request->profileId());

        return Inertia::render('Calendar/Index', [
            'month' => $month->format('Y-m'),
            'today' => $today->toDateString(),
            'escopo' => $request->scope(),
            'events' => array_map(fn(CalendarEvent $e) => $this->presenter->event($e), $events),
            'profile' => $profiles->profileSummary($profile),
            'profiles' => $calendar->profiles($user),
        ]);
    }

    public function ics(Concurso $concurso): HttpResponse
    {
        $concurso->loadMissing('orgao');
        $body = $this->presenter->ics($concurso, route('concursos.show', $concurso), CarbonImmutable::instance($this->clock->now()));

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"concurso-{$concurso->id}.ics\"",
        ]);
    }
}
