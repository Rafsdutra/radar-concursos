<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Models\Concurso;
use App\Models\Document;

/**
 * Monta o pedido ao LLM de um documento: o PDF original quando ele foi marcado para isso
 * (sem texto extraível ou quadro de cargos não lido) e cabe no limite; senão o texto, cortado no limite.
 */
final readonly class BuildLlmRequest
{
    public function __construct(
        private int $maxInputChars = 200000,
        private int $pdfMaxBytes = 20 * 1024 * 1024,
    ) {}

    public function __invoke(Document $doc): ?LlmRequest
    {
        if ($doc->concurso_id === null) {
            return null;
        }
        $concurso = Concurso::query()->with('orgao')->find($doc->concurso_id);
        if ($concurso === null) {
            return null;
        }
        $context = ['orgao' => $concurso->orgao->nome, 'titulo' => $concurso->titulo, 'uf' => $concurso->uf];
        $text = trim((string) $doc->texto);
        $length = mb_strlen($text);

        if ($doc->llm_input === LlmRequest::INPUT_PDF && $this->pdfFits($doc)) {
            return new LlmRequest($doc->id, $context, LlmRequest::INPUT_PDF, pdfPath: $doc->path, textChars: $length);
        }
        if ($text === '') {
            return null;
        }
        $truncated = $length > $this->maxInputChars;

        return new LlmRequest(
            documentId: $doc->id,
            context: $context,
            input: LlmRequest::INPUT_TEXT,
            text: $truncated ? mb_substr($text, 0, $this->maxInputChars) : $text,
            truncated: $truncated,
            textChars: $length,
        );
    }

    private function pdfFits(Document $doc): bool
    {
        $isPdf = str_contains((string) $doc->mime, 'pdf') || str_ends_with(strtolower((string) $doc->path), '.pdf');

        return $isPdf && $doc->path !== null && $doc->size_bytes !== null && $doc->size_bytes <= $this->pdfMaxBytes;
    }
}
