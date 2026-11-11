<?php

declare(strict_types=1);

use App\Application\Exceptions\BusinessRuleViolation;
use App\Application\Exceptions\NotFound;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        channels: __DIR__ . '/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
        ]);

        // Atrás de proxy reverso (Caddy/Nginx/Traefik) na VPS.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Erros da camada Application traduzidos para HTTP (os controllers não fazem try/catch).
        $exceptions->map(NotFound::class, fn(NotFound $e) => new NotFoundHttpException($e->getMessage(), $e));
        $exceptions->render(fn(BusinessRuleViolation $e, Request $request) => $request->expectsJson()
            ? response()->json(['message' => $e->getMessage()], 422)
            : back()->with('error', $e->getMessage()));
        $exceptions->dontReport([BusinessRuleViolation::class, NotFound::class]);
    })->create();
