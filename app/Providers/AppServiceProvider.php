<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Lazy loading, atributos inexistentes e mass assignment silencioso viram erro fora de produção.
        Model::shouldBeStrict(! $this->app->isProduction());

        Carbon::setLocale('pt_BR');
        Vite::prefetch(concurrency: 3);

        // Limite geral das rotas web autenticadas e das públicas.
        RateLimiter::for('web', fn(Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('public', fn(Request $request) => Limit::perMinute(30)->by((string) $request->ip()));
    }
}
