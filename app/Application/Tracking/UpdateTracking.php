<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Application\Contracts\CountCache;
use App\Domain\Enums\StatusPessoal;
use App\Models\Concurso;
use App\Models\User;
use App\Models\UserConcurso;

/**
 * Caso de uso: acompanhamento pessoal (favorito, interessado/inscrito/descartado, anotações).
 * Marcar "inscrito" ou "interessado" implica acompanhar (favoritar), salvo se o favorito
 * vier explicitamente na mesma alteração.
 */
final readonly class UpdateTracking
{
    public function __construct(private CountCache $counts) {}

    /** @param  array{favorito?: bool, status_pessoal?: string|null, anotacoes?: string|null}  $changes */
    public function __invoke(User $user, Concurso $concurso, array $changes): UserConcurso
    {
        $tracking = UserConcurso::query()->firstOrNew(['user_id' => $user->id, 'concurso_id' => $concurso->id]);
        $tracking->fill($changes);

        $status = isset($changes['status_pessoal']) ? StatusPessoal::tryFrom((string) $changes['status_pessoal']) : null;
        if (in_array($status, [StatusPessoal::Inscrito, StatusPessoal::Interessado], true) && ! array_key_exists('favorito', $changes)) {
            $tracking->favorito = true;
        }
        $tracking->favorito ??= false;
        $tracking->save();
        // Descartados e favoritos mudam as contagens deste usuário.
        $this->counts->bump("user:{$user->id}");

        return $tracking;
    }
}
