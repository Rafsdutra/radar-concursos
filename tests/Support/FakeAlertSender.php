<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Contracts\AlertSender;
use App\Application\Notifications\AlertMessage;
use App\Domain\Enums\NotificationChannel;
use App\Models\User;
use RuntimeException;

/** AlertSender em memória para os testes (sem rede, sem Laravel Notifications). */
final class FakeAlertSender implements AlertSender
{
    /** @var list<array{user: int, channel: string, message: AlertMessage}> */
    public array $sent = [];

    /** @var list<array{user: int, messages: list<AlertMessage>}> */
    public array $digests = [];

    /** @var array<int, bool> */
    public array $pushTargets = [];

    /** @var list<string> canais que devem falhar */
    public array $failing = [];

    public function send(User $user, AlertMessage $message, NotificationChannel $channel): void
    {
        if (in_array($channel->value, $this->failing, true)) {
            throw new RuntimeException("Falha simulada em {$channel->value}");
        }
        $this->sent[] = ['user' => $user->id, 'channel' => $channel->value, 'message' => $message];
    }

    public function sendDigest(User $user, array $messages): void
    {
        $this->digests[] = ['user' => $user->id, 'messages' => $messages];
    }

    public function hasPushTarget(User $user): bool
    {
        return $this->pushTargets[$user->id] ?? false;
    }

    /** @return list<string> "tipo@canal" do usuário */
    public function sentTo(User $user): array
    {
        return array_values(array_map(
            static fn(array $s) => $s['message']->type->value . '@' . $s['channel'],
            array_filter($this->sent, static fn(array $s) => $s['user'] === $user->id),
        ));
    }
}
