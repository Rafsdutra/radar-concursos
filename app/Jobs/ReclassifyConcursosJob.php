<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Concursos\ReclassifyConcursos;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Reaplica os critérios globais a todos os concursos (após o admin mudá-los). */
class ReclassifyConcursosJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function handle(ReclassifyConcursos $reclassify): void
    {
        $reclassify();
    }
}
