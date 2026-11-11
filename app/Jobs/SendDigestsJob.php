<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Notifications\SendDailyDigests;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Resumo diário por e-mail (roda de hora em hora; cada usuário no seu horário). */
class SendDigestsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct()
    {
        $this->onQueue('notifications');
    }

    public function handle(SendDailyDigests $digests): void
    {
        $digests();
    }
}
