<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Http;

/**
 * Parser de robots.txt (grupos por user-agent, Allow/Disallow com `*` e `$`,
 * regra mais longa vence, Allow vence em empate).
 */
final class RobotsTxt
{
    /** @param  list<array{allow: bool, pattern: string}>  $rules */
    private function __construct(private readonly array $rules) {}

    public static function allowAll(): self
    {
        return new self([]);
    }

    public static function parse(string $content, string $userAgent): self
    {
        $token = mb_strtolower(trim((string) preg_split('/[\s\/]/', $userAgent)[0]));

        /** @var array<string, list<array{allow: bool, pattern: string}>> $groups */
        $groups = [];
        $currentAgents = [];
        $lastWasAgent = false;

        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = mb_strtolower($field);

            if ($field === 'user-agent') {
                if (! $lastWasAgent) {
                    $currentAgents = [];
                }
                $currentAgents[] = mb_strtolower($value);
                $groups[mb_strtolower($value)] ??= [];
                $lastWasAgent = true;

                continue;
            }

            $lastWasAgent = false;
            if ($field !== 'allow' && $field !== 'disallow') {
                continue;
            }
            if ($field === 'disallow' && $value === '') {
                continue; // "Disallow:" vazio = permite tudo
            }
            foreach ($currentAgents as $agent) {
                $groups[$agent][] = ['allow' => $field === 'allow', 'pattern' => $value];
            }
        }

        $rules = $groups[$token] ?? null;
        if ($rules === null) {
            foreach ($groups as $agent => $agentRules) {
                if ($agent !== '*' && $token !== '' && str_contains($token, $agent)) {
                    $rules = $agentRules;
                    break;
                }
            }
        }

        return new self($rules ?? $groups['*'] ?? []);
    }

    public function isAllowed(string $url): bool
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '/');
        $query = parse_url($url, PHP_URL_QUERY);
        if ($path === '') {
            $path = '/';
        }
        if (is_string($query) && $query !== '') {
            $path .= '?' . $query;
        }

        $best = null;
        foreach ($this->rules as $rule) {
            if (! $this->matches($rule['pattern'], $path)) {
                continue;
            }
            $len = strlen($rule['pattern']);
            if ($best === null || $len > $best['len'] || ($len === $best['len'] && $rule['allow'])) {
                $best = ['len' => $len, 'allow' => $rule['allow']];
            }
        }

        return $best === null || $best['allow'];
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $pattern = rtrim($pattern, '$');
        $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . ($anchored ? '$' : '') . '#';

        return (bool) preg_match($regex, $path);
    }
}
