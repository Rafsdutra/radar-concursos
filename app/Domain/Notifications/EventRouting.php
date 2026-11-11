<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\NotificationType;

/**
 * Decide que tipo de notificação um evento de concurso gera para um usuário, conforme o
 * concurso casar com algum perfil dele (com alerta ligado) e/ou estar nos favoritos.
 */
final class EventRouting
{
    public static function typeFor(ConcursoEventType $event, bool $matchesProfile, bool $favorito): ?NotificationType
    {
        return match (true) {
            $event === ConcursoEventType::Descoberto => $matchesProfile ? NotificationType::NovoConcurso : null,
            $event === ConcursoEventType::EditalPublicado => $matchesProfile || $favorito ? NotificationType::EditalPublicado : null,
            $event === ConcursoEventType::InscricoesAbertas => $matchesProfile || $favorito ? NotificationType::InscricoesAbertas : null,
            $event->isRelevantChange() => $favorito ? NotificationType::AlteracaoFavorito : null,
            default => null,
        };
    }
}
