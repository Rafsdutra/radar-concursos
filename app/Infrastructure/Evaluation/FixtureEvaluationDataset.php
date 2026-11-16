<?php

declare(strict_types=1);

namespace App\Infrastructure\Evaluation;

use App\Application\Contracts\EvaluationDataset;
use App\Application\Evaluation\EvaluationCase;
use App\Application\Evaluation\ExpectedEdital;
use App\Domain\Support\Typed;
use RuntimeException;

/**
 * Conjunto de avaliação em `tests/Fixtures/eval/<edital>/`:
 * - `edital.txt.gz`: texto do edital (como saiu do pdftotext);
 * - `ia.json`: resposta guardada da IA; `caso.json`: origem e como a IA leu (`ia_meta`);
 * - `esperado.json`: gabarito conferido no edital (sem ele, o edital fica fora da conta).
 */
final readonly class FixtureEvaluationDataset implements EvaluationDataset
{
    public function __construct(private string $directory) {}

    public function cases(?string $only = null): array
    {
        $cases = [];
        foreach (glob($this->directory . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $slug = basename($dir);
            if ($only !== null && $slug !== $only) {
                continue;
            }
            $text = gzdecode((string) file_get_contents("{$dir}/edital.txt.gz"));
            if ($text === false) {
                throw new RuntimeException("Texto ilegível: {$dir}/edital.txt.gz");
            }
            $expected = self::json("{$dir}/esperado.json");
            $cases[] = new EvaluationCase(
                slug: $slug,
                text: $text,
                llmPayload: self::json("{$dir}/ia.json"),
                llmMeta: Typed::map((self::json("{$dir}/caso.json") ?? [])['ia_meta'] ?? []),
                expected: $expected === null ? null : ExpectedEdital::fromArray($expected),
            );
        }

        return $cases;
    }

    public function saveDraft(string $slug, array $draft): string
    {
        $path = "{$this->directory}/{$slug}/esperado.rascunho.json";
        file_put_contents($path, json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

        return $path;
    }

    /** @return array<string, mixed>|null */
    private static function json(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return is_array($data) ? Typed::map($data) : null;
    }
}
