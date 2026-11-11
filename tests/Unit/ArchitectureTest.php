<?php

declare(strict_types=1);

/*
 * Fronteiras da Clean Architecture verificadas no CI.
 *
 *   Domain          regras puras (só PHP, intl e Carbon)
 *   Application     casos de uso + portas (interfaces); pode usar os models Eloquent
 *                   (decisão: Eloquent como persistência), mas não facades, helpers globais,
 *                   infraestrutura nem camada de entrega
 *   Infrastructure  implementações das portas (Eloquent/SQL, HTTP, cache, filas)
 *   Http/Console    entrega: chamam casos de uso; nunca a infraestrutura diretamente
 */

const LARAVEL_HELPERS = ['now', 'today', 'config', 'app', 'resolve', 'request', 'auth', 'cache', 'logger', 'info', 'dispatch', 'event', 'session', 'env'];

arch('o domínio é puro: não conhece framework nem as outras camadas')
    ->expect('App\Domain')
    ->not->toUse([
        'Illuminate', 'Laravel', 'Inertia', 'Symfony',
        'App\Models', 'App\Application', 'App\Infrastructure', 'App\Http', 'App\Console', 'App\Jobs', 'App\Providers',
    ]);

arch('o domínio não usa helpers globais do Laravel')
    ->expect('App\Domain')
    ->not->toUse(LARAVEL_HELPERS);

arch('a aplicação não depende de infraestrutura, entrega, facades ou helpers globais')
    ->expect('App\Application')
    ->not->toUse([
        'App\Infrastructure', 'App\Http', 'App\Console', 'App\Jobs', 'App\Providers',
        'Illuminate\Support\Facades', 'Inertia',
        ...LARAVEL_HELPERS,
    ]);

arch('a entrega (HTTP e console) não acessa a infraestrutura diretamente')
    ->expect(['App\Http', 'App\Console'])
    ->not->toUse(['App\Infrastructure', 'Illuminate\Support\Facades\DB']);

arch('controllers são finos: validação em FormRequest, consultas e regras na Application')
    ->expect('App\Http\Controllers')
    ->not->toUse([
        'Illuminate\Http\Request', 'Illuminate\Database', 'Illuminate\Support\Facades',
        'App\Models\Uf', 'App\Models\Banca', 'App\Models\Municipio', 'App\Models\UserConcurso',
        'App\Models\SourceRun', 'App\Models\Setting', 'App\Domain\Normalization',
        'App\Application\Contracts',
    ]);

arch('a infraestrutura não depende da camada de entrega')
    ->expect('App\Infrastructure')
    ->not->toUse(['App\Http', 'App\Console']);

arch('portas da aplicação são interfaces')
    ->expect(['App\Application\Contracts', 'App\Application\Collection\Contracts'])
    ->toBeInterfaces();

arch('classes do domínio são finais (sem herança acidental)')
    ->expect('App\Domain')
    ->classes()
    ->toBeFinal();

arch('todo arquivo da aplicação declara strict_types')
    ->expect('App')
    ->toUseStrictTypes();

arch('sem funções de depuração esquecidas')
    ->preset()->php();

arch('sem funções inseguras')
    ->preset()->security();
