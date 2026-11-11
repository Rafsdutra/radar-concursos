<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Http;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Guarda o conteúdo bruto coletado (HTML/JSON/PDF) para auditoria e reprocessamento.
 * Endereçado por hash: o mesmo conteúdo nunca é gravado duas vezes.
 */
final readonly class RawStore
{
    public function __construct(private string $diskName = 'local') {}

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName);
    }

    /** @return array{hash: string, path: string} */
    public function put(string $url, string $body, ?string $contentType = null): array
    {
        $hash = hash('sha256', $body);
        $host = (string) (parse_url($url, PHP_URL_HOST) ?: 'unknown');
        $path = sprintf('raw/%s/%s/%s.%s', $host, substr($hash, 0, 2), $hash, $this->extension($contentType, $url));

        if (! $this->disk()->exists($path)) {
            $this->disk()->put($path, $body);
        }

        return ['hash' => $hash, 'path' => $path];
    }

    public function get(string $path): ?string
    {
        return $this->disk()->exists($path) ? $this->disk()->get($path) : null;
    }

    private function extension(?string $contentType, string $url): string
    {
        $ct = mb_strtolower((string) $contentType);

        return match (true) {
            str_contains($ct, 'pdf') || str_ends_with(mb_strtolower($url), '.pdf') => 'pdf',
            str_contains($ct, 'json') => 'json',
            str_contains($ct, 'xml') => 'xml',
            str_contains($ct, 'text/plain') => 'txt',
            default => 'html',
        };
    }
}
