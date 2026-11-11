<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Domain\Enums\NotificationType;
use JsonSerializable;

/**
 * Conteúdo de um alerta, independente do canal (sininho, push, e-mail).
 * `reference` identifica o fato notificado e compõe a chave de idempotência.
 */
final readonly class AlertMessage implements JsonSerializable
{
    public function __construct(
        public NotificationType $type,
        public string $reference,
        public string $title,
        public string $body,
        /** Caminho relativo no app (ex.: /concursos/12). */
        public string $path,
        public ?int $concursoId = null,
        public ?int $eventId = null,
        /** Área prioritária (TI / Técnico em Enfermagem): destaque no push e no e-mail. */
        public bool $prioritario = false,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            type: NotificationType::from((string) $data['type']),
            reference: (string) $data['reference'],
            title: (string) $data['title'],
            body: (string) $data['body'],
            path: (string) $data['path'],
            concursoId: isset($data['concurso_id']) ? (int) $data['concurso_id'] : null,
            eventId: isset($data['event_id']) ? (int) $data['event_id'] : null,
            prioritario: (bool) ($data['prioritario'] ?? false),
        );
    }

    /** @return array{type: string, type_label: string, reference: string, title: string, body: string, path: string, concurso_id: int|null, event_id: int|null, prioritario: bool} */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'reference' => $this->reference,
            'title' => $this->title,
            'body' => $this->body,
            'path' => $this->path,
            'concurso_id' => $this->concursoId,
            'event_id' => $this->eventId,
            'prioritario' => $this->prioritario,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
