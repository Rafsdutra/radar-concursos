<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Subscription do navegador (PushSubscription.toJSON()) + codificação suportada. */
final class PushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'url:https', 'max:500'],
            'keys.p256dh' => [$this->isMethod('DELETE') ? 'nullable' : 'required', 'string', 'max:255'],
            'keys.auth' => [$this->isMethod('DELETE') ? 'nullable' : 'required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'in:aesgcm,aes128gcm'],
        ];
    }

    public function endpoint(): string
    {
        return (string) $this->validated('endpoint');
    }

    public function publicKey(): ?string
    {
        $v = $this->validated('keys.p256dh');

        return is_string($v) ? $v : null;
    }

    public function authToken(): ?string
    {
        $v = $this->validated('keys.auth');

        return is_string($v) ? $v : null;
    }

    public function contentEncoding(): string
    {
        $v = $this->validated('content_encoding');

        return is_string($v) ? $v : 'aes128gcm';
    }
}
