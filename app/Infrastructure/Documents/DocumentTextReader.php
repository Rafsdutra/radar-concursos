<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use App\Application\Collection\Exceptions\SourceException;
use App\Application\Contracts\DocumentTextExtractor;
use App\Application\Documents\ExtractedText;
use App\Application\Documents\FetchedDocument;
use App\Infrastructure\Sources\Http\RawStore;
use Smalot\PdfParser\Parser as PdfParser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Texto do documento: `pdftotext -layout` (preserva as colunas dos quadros de cargos),
 * com o smalot/pdfparser como alternativa; HTML vira texto corrido.
 */
final readonly class DocumentTextReader implements DocumentTextExtractor
{
    private const int MIN_TEXT = 200;

    public function __construct(private RawStore $store) {}

    public function extract(FetchedDocument $document): ExtractedText
    {
        $bytes = $this->store->get($document->path);
        if ($bytes === null) {
            throw new SourceException("Conteúdo bruto não encontrado: {$document->path}");
        }

        if ($document->isPdf() || str_starts_with($bytes, '%PDF')) {
            return $this->pdf($bytes);
        }

        return new ExtractedText(self::clean($this->html($bytes)), 'html');
    }

    public function pdf(string $bytes): ExtractedText
    {
        $tmp = sys_get_temp_dir() . '/edital-' . bin2hex(random_bytes(12)) . '.pdf';
        file_put_contents($tmp, $bytes);
        try {
            $process = new Process(['pdftotext', '-layout', '-enc', 'UTF-8', $tmp, '-']);
            $process->setTimeout(120);
            $process->run();
            $text = $process->isSuccessful() ? self::clean($process->getOutput()) : '';
            if (mb_strlen(trim($text)) >= self::MIN_TEXT) {
                return new ExtractedText($text, 'pdftotext', substr_count($process->getOutput(), "\f") ?: null);
            }

            try {
                $parsed = (new PdfParser())->parseContent($bytes);

                return new ExtractedText(self::clean($parsed->getText()), 'pdfparser', count($parsed->getPages()));
            } catch (Throwable) {
                return new ExtractedText($text, 'pdftotext');
            }
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Texto de um intervalo de páginas, na ordem de leitura (sem -layout: as colunas do diário
     * oficial saem uma depois da outra). Páginas separadas por "\f".
     */
    public function pdfPages(string $bytes, int $first, int $last): string
    {
        $tmp = sys_get_temp_dir() . '/diario-' . bin2hex(random_bytes(12)) . '.pdf';
        file_put_contents($tmp, $bytes);
        try {
            $process = new Process(['pdftotext', '-enc', 'UTF-8', '-f', (string) $first, '-l', (string) $last, $tmp, '-']);
            $process->setTimeout(120);
            $process->run();

            return $process->isSuccessful() ? $process->getOutput() : '';
        } finally {
            @unlink($tmp);
        }
    }

    private function html(string $html): string
    {
        $crawler = new Crawler($html);
        $crawler->filter('script, style, noscript, nav, header, footer')->each(function (Crawler $n): void {
            foreach ($n as $node) {
                $node->parentNode?->removeChild($node);
            }
        });
        $body = $crawler->filter('main, article, body')->first();

        return $body->count() > 0 ? $body->text('', false) : strip_tags($html);
    }

    private static function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\f", "\0"], ["\n", "\n", "\n", ''], $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8, ISO-8859-1');
        }

        return (string) preg_replace("/\n{4,}/", "\n\n\n", $text);
    }
}
