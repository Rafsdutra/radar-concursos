<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\NotificationType;

/**
 * Decide que tipo de notificação um evento de concurso gera para um usuário, conforme o
 * concurso casar com algum perfil dele (com alerta ligado), estar "a confirmar" para ele
 * (nada reprova, mas falta salário ou formação; só com "incluir a confirmar" ligado) e/ou
 * estar nos favoritos.
 *
 * "A confirmar" avisa da descoberta, do edital e das inscrições, como um concurso compatível:
 * a notícia de um concurso grande costuma chegar antes do edital, sem o salário de cada cargo.
 * Mudanças de dados ficam só para os favoritos.
 */
final class EventRouting
{
    public static function typeFor(ConcursoEventType $event, bool $matchesProfile, bool $favorito, bool $aConfirmar = false): ?NotificationType
    {
        $interested = $matchesProfile || $aConfirmar;

        return match (true) {
            $event === ConcursoEventType::Descoberto => $interested ? NotificationType::NovoConcurso : null,
            $event === ConcursoEventType::EditalPublicado => $interested || $favorito ? NotificationType::EditalPublicado : null,
            $event === ConcursoEventType::InscricoesAbertas => $interested || $favorito ? NotificationType::InscricoesAbertas : null,
            $event->isRelevantChange() => $favorito ? NotificationType::AlteracaoFavorito : null,
            default => null,
        };
    }
}
