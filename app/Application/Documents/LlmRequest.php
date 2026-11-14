<?php

declare(strict_types=1);

namespace App\Application\Documents;

/**
 * Pedido de extração de um edital ao LLM: o texto (já cortado no limite) ou o PDF original,
 * para quando a leitura por regras não achou o quadro de cargos ou o PDF não tem texto (escaneado).
 */
final readonly class LlmRequest
{
    public const string INPUT_TEXT = 'text';

    public const string INPUT_PDF = 'pdf';

    /**
     * @param  array{orgao: string, titulo: string, uf: string|null}  $context
     */
    public function __construct(
        public int $documentId,
        public array $context,
        public string $input,
        public ?string $text = null,
        public ?string $pdfPath = null,
        public bool $truncated = false,
        public int $textChars = 0,
    ) {}

    public function isPdf(): bool
    {
        return $this->input === self::INPUT_PDF;
    }

    /**
     * Metadados gravados na sugestão (aparecem na revisão).
     *
     * @return array{input: string, truncated: bool, text_chars: int, sent_chars: int}
     */
    public function meta(): array
    {
        return [
            'input' => $this->input,
            'truncated' => $this->truncated,
            'text_chars' => $this->textChars,
            'sent_chars' => $this->text === null ? 0 : mb_strlen($this->text),
        ];
    }
}
