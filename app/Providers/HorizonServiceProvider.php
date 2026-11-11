<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /** Painel do Horizon restrito a administradores (inclusive em produção). */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn(?User $user = null): bool => $user?->isAdmin() ?? false);
    }
}
