<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Perfil, senha e 2FA. As ações em si são rotas do Fortify
 * (user-profile-information, user-password, two-factor-authentication...).
 */
class SecurityController extends Controller
{
    public function __invoke(
        #[CurrentUser]
        User $user,
    ): Response {
        return Inertia::render('Settings/Security', [
            'twoFactorEnabled' => $user->two_factor_secret !== null,
            'twoFactorConfirmed' => $user->two_factor_confirmed_at !== null,
        ]);
    }
}
