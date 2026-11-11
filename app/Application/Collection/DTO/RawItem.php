<?php

declare(strict_types=1);

namespace App\Application\Collection\DTO;

/**
 * Item de uma listagem (uma linha da página de concursos de um agregador,
 * um diário oficial etc.). `meta` guarda o que a listagem já informa.
 */
final readonly class RawItem
{
    /** @param  array<string, mixed>  $meta */
    public function __construct(
        public string $url,
        public string $title,
        public ?string $externalId = null,
        public ?string $uf = null,
        public array $meta = [],
    ) {}

    /** Hash dos dados da listagem: se não mudou desde a última coleta, o detalhe é pulado. */
    public function listingHash(): string
    {
        return hash('sha256', (string) json_encode([$this->url, $this->title, $this->uf, $this->meta], JSON_UNESCAPED_UNICODE));
    }
}
