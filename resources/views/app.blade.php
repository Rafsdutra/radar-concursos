<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#111115">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/icons/icon-192.png">

        {{-- Tema escuro por padrão; aplica antes do primeiro paint (o claro só se o usuário escolheu) --}}
        <script>
            (function () {
                var light = false;
                try { light = localStorage.getItem('theme') === 'light'; } catch (e) {}
                if (!light) document.documentElement.classList.add('dark');
            })();
        </script>

        <title inertia>{{ config('app.name') }}</title>

        @routes
        @vite(['resources/js/app.ts', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
