<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use Illuminate\Notifications\DatabaseNotification;

final class NotificationPresenter
{
    /** @return array<string, mixed> */
    public function item(DatabaseNotification $n): array
    {
        $data = (array) $n->data;

        return [
            'id' => $n->id,
            'type' => $data['type'] ?? $n->type,
            'type_label' => $data['type_label'] ?? null,
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'path' => $data['path'] ?? null,
            'prioritario' => (bool) ($data['prioritario'] ?? false),
            'read' => $n->read_at !== null,
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
