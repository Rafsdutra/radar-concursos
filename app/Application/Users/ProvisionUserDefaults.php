<?php

declare(strict_types=1);

namespace App\Application\Users;

use App\Application\Contracts\InterestCriteriaRepository;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationFrequency;
use App\Domain\Enums\NotificationType;
use App\Models\User;

/**
 * Cria o perfil de filtro padrão (cópia dos critérios globais) e as preferências de
 * notificação iniciais de um usuário. Idempotente.
 */
final readonly class ProvisionUserDefaults
{
    public function __construct(private InterestCriteriaRepository $criteria) {}

    public function __invoke(User $user): void
    {
        if (! $user->filterProfiles()->exists()) {
            $user->filterProfiles()->create([
                'nome' => 'Padrão',
                'criteria' => $this->criteria->get()->toArray(),
                'is_default' => true,
                'notify' => true,
            ]);
        }

        foreach (NotificationType::cases() as $type) {
            if ($type->adminOnly() && ! $user->isAdmin()) {
                continue;
            }

            foreach (NotificationChannel::cases() as $channel) {
                $user->notificationPreferences()->firstOrCreate(
                    ['notification_type' => $type, 'channel' => $channel],
                    [
                        // Push desligado até o usuário ativar no dispositivo.
                        'enabled' => $channel !== NotificationChannel::WebPush,
                        'frequency' => $channel === NotificationChannel::Mail && $type === NotificationType::NovoConcurso
                            ? NotificationFrequency::DigestDiario
                            : NotificationFrequency::Imediato,
                    ],
                );
            }
        }
    }
}
