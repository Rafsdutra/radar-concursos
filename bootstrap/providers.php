<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\ArchitectureServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    ArchitectureServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
];
