<?php

declare(strict_types=1);

/*
 * Só o que difere do padrão do pacote (o resto vem de vendor/inertiajs/inertia-laravel/config/inertia.php).
 * As páginas ficam em resources/js/Pages: o padrão do Inertia 3 é "pages" minúsculo, o que passa no Windows
 * e no macOS, mas quebra o assertInertia no Linux (CI), onde o sistema de arquivos diferencia maiúsculas.
 */
return [
    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['vue', 'ts', 'js'],
    ],
];
