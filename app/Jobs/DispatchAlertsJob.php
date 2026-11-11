<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Notifications\DispatchConcursoEvents;
use App\Application\Notifications\FlushDeferredAlerts;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Eventos novos → alertas; e os pushes adiados pelo horário de silêncio que já podem sair. */
class DispatchAlertsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $uniqueFor = 300;

    public function __construct()
    {
        $this->onQueue('notifications');
    }

    public function handle(DispatchConcursoEvents $dispatch, FlushDeferredAlerts $flush): void
    {
        // Lotes de até 200 eventos; repete enquanto houver (ex.: depois de uma coleta grande).
        for ($i = 0; $i < 20; $i++) {
            $result = $dispatch();
            if ($result === null || $result['events'] === 0) {
                break;
            }
        }
        $flush();
    }
}
