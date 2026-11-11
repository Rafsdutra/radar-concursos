<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Notifications\SendScheduledReminders;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Lembretes diários de prazo de inscrição e de prova. */
class SendRemindersJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct()
    {
        $this->onQueue('notifications');
    }

    public function handle(SendScheduledReminders $reminders): void
    {
        $reminders();
    }
}
