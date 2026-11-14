<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\LlmSwitch;
use App\Models\Setting;

/** Interruptor da IA guardado na tabela settings (ligado por padrão quando o servidor está configurado). */
final readonly class SettingsLlmSwitch implements LlmSwitch
{
    public const string KEY = 'llm_enabled';

    public function __construct(
        private bool $configured,
        private string $apiKey,
    ) {}

    public function available(): bool
    {
        return $this->configured && $this->apiKey !== '';
    }

    public function isOn(): bool
    {
        return $this->available() && (bool) Setting::get(self::KEY, true);
    }

    public function set(bool $on): void
    {
        Setting::put(self::KEY, $on);
    }
}
