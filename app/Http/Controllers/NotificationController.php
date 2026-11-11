<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Notifications\NotificationCenter;
use App\Application\Notifications\NotificationSettings;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationFrequency;
use App\Http\Presenters\NotificationPresenter;
use App\Http\Requests\NotificationIndexRequest;
use App\Http\Requests\UpdateNotificationSettingsRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Central de notificações (sininho) e preferências por canal. */
class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationCenter $center,
        private readonly NotificationPresenter $presenter,
    ) {}

    public function index(
        NotificationIndexRequest $request,
        #[CurrentUser]
        User $user,
        NotificationSettings $settings,
    ): Response {
        $page = $this->center->list($user, $request->onlyUnread());
        $page->withQueryString();

        return Inertia::render('Notifications/Index', [
            'notifications' => $page->through($this->presenter->item(...)),
            'filtro' => $request->onlyUnread() ? 'nao_lidas' : 'todas',
            'settings' => $settings->get($user),
            'channels' => NotificationChannel::options(),
            'frequencies' => NotificationFrequency::options(),
        ]);
    }

    /** Marca como lida e abre o concurso (ou a página) do alerta. */
    public function open(#[CurrentUser] User $user, string $id): RedirectResponse
    {
        return redirect($this->center->markRead($user, $id));
    }

    public function readAll(#[CurrentUser] User $user): RedirectResponse
    {
        $this->center->markAllRead($user);

        return back();
    }

    public function updateSettings(UpdateNotificationSettingsRequest $request, #[CurrentUser] User $user, NotificationSettings $settings): RedirectResponse
    {
        $settings->update($user, $request->toData());

        return back()->with('success', 'Preferências salvas.');
    }
}
