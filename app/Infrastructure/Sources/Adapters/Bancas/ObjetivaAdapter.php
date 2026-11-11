<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\Bancas;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Normalization\PtDateParser;
use App\Infrastructure\Sources\Http\HttpResult;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Objetiva Concursos (concursos.objetivas.com.br) — banca do RS.
 *
 * Listagem: /index/abertos/ (inscrições abertas) e /index/1/ (em andamento): título no formato
 * "SOLEDADE/RS - Câmara Municipal - Concurso Público 01/2026" e período de inscrições.
 * Detalhe: /informacoes/{id}/ com as publicações (PDFs no domínio anexos-r2.selecao.net.br).
 *
 * robots.txt (verificado em 11/2026): proíbe /admin/, /painel/ e /uploads/; listagem e detalhe liberados.
 */
class ObjetivaAdapter extends AbstractBancaAdapter
{
    private const array DEFAULT_PATHS = ['/index/abertos/', '/index/1/'];

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $seen = [];
        foreach ((array) ($this->config['listing_paths'] ?? self::DEFAULT_PATHS) as $path) {
            $result = $this->fetchListingPage($this->baseUrl() . $path);
            if ($result === null) {
                continue;
            }
            foreach ($this->parseListing($this->crawler($result)) as $item) {
                if (! isset($seen[$item->url])) {
                    $seen[$item->url] = true;
                    yield $item;
                }
            }
        }
    }

    /** @return list<RawItem> */
    public function parseListing(Crawler $page): array
    {
        $items = [];
        $ufs = $this->ufs();
        $page->filter('ul.lista li.item')->each(function (Crawler $li) use (&$items, $ufs): void {
            $link = $li->filter('h3 a')->first();
            if ($link->count() === 0) {
                return;
            }
            $title = trim($link->text('', true));
            $parsed = self::parseTitle($title);
            if ($parsed['uf'] === null || ! in_array($parsed['uf'], $ufs, true)) {
                return;
            }
            $dates = $li->filter('.inscricoes-info-mobile-only b')->each(fn(Crawler $b) => trim($b->text()));

            $items[] = new RawItem(
                url: (string) $link->link()->getUri(),
                title: $title,
                externalId: preg_match('#/informacoes/(\d+)#', (string) $link->attr('href'), $m) ? $m[1] : null,
                uf: $parsed['uf'],
                meta: [
                    'tipo' => $this->text($li, 'p.tipo'),
                    'inscricoes' => implode(' a ', $dates),
                ],
            );
        });

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $result = $this->http->get($item->url);

        return $this->parseDetail($this->crawler($result), $item, $result->hash, $result->path);
    }

    public function parseDetail(Crawler $page, RawItem $item, ?string $rawHash = null, ?string $rawPath = null): RawConcurso
    {
        $title = $this->text($page, '#TopoInformacoes .dados h2') ?? $item->title;
        $parsed = self::parseTitle($title);
        $insc = $this->text($page, '#blocoInformacoesGerais p.insc') ?? (string) ($item->meta['inscricoes'] ?? '');
        // "09/11/2026 13:00 a 09/12/2026 13:00": sem os horários, para o intervalo ser reconhecido.
        $insc = (string) preg_replace('/\s+\d{1,2}:\d{2}(?::\d{2})?/', '', $insc);
        [$inicio, $fim] = PtDateParser::parseRange($insc, $this->today());
        $situacao = mb_strtolower((string) $this->text($page, '#blocoInformacoesGerais p.situacaoConcurso'));
        $tipo = mb_strtolower((string) ($this->text($page, '#TopoInformacoes .dados p.tipo') ?? $item->meta['tipo'] ?? ''));

        $links = $page->filter('#blocoPublicacoes li a[href]')->each(function (Crawler $a): ?array {
            $href = (string) $a->link()->getUri();
            if (! preg_match('/\.pdf(\?|$)/i', $href)) {
                return null;
            }
            $label = trim((string) ($a->attr('data-astv') ?: $a->text('', true)));

            return ['url' => $href, 'title' => $label];
        });
        [$documents, $edital] = $this->documents(array_values(array_filter($links)));

        return new RawConcurso(
            url: $item->url,
            titulo: $title,
            orgaoNome: $parsed['orgao'],
            uf: $parsed['uf'],
            municipioNome: $parsed['municipio'],
            statusHint: str_contains($situacao, 'finaliz') ? ConcursoStatus::Homologado : null,
            tipo: str_contains($tipo, 'seletivo') ? 'processo_seletivo' : 'concurso_publico',
            numeroEdital: $parsed['edital'],
            bancaNome: 'Objetiva Concursos',
            urlEdital: $edital,
            inscricaoInicio: $inicio,
            inscricaoFim: $fim,
            documents: $documents,
            links: [$this->baseUrl()],
            confianca: 0.6,
            externalId: $item->externalId,
            rawHash: $rawHash,
            rawPath: $rawPath,
        );
    }

    /**
     * O site declara ISO-8859-1 no <meta>, mas o cliente HTTP já converteu o corpo para UTF-8
     * (pelo Content-Type): força UTF-8 para o DomCrawler não decodificar de novo.
     */
    protected function crawler(HttpResult $result): Crawler
    {
        return self::utf8Crawler($result->body, $result->url);
    }

    public static function utf8Crawler(string $html, string $url): Crawler
    {
        $crawler = new Crawler(null, $url);
        $crawler->addHtmlContent($html, 'UTF-8');

        return $crawler;
    }

    /**
     * "SOLEDADE/RS - Câmara Municipal - Concurso Público 01/2026"
     *
     * @return array{orgao: string, municipio: string|null, uf: string|null, edital: string|null}
     */
    public static function parseTitle(string $title): array
    {
        $parts = array_map('trim', preg_split('/\s+[-–]\s+/u', $title) ?: [$title]);
        $municipio = null;
        $uf = null;
        if (preg_match('/^(.+?)\s*\/\s*([A-Z]{2})$/u', $parts[0], $m)) {
            $municipio = mb_convert_case(mb_strtolower($m[1]), MB_CASE_TITLE);
            $municipio = (string) preg_replace_callback('/\b(De|Da|Do|Das|Dos|E)\b/u', static fn($x) => mb_strtolower($x[0]), $municipio);
            $uf = $m[2];
        }
        $orgao = $parts[1] ?? $parts[0];
        if ($municipio !== null && preg_match('/^(c[âa]mara|prefeitura|munic[íi]pio|fundo|instituto|servi[çc]o|autarquia|cons[óo]rcio|fundação)/iu', $orgao)
            && ! str_contains(mb_strtolower($orgao), mb_strtolower($municipio))) {
            $orgao .= " de {$municipio}";
        }
        $edital = preg_match('/(\d{1,4})\s*\/\s*(\d{4})\s*$/u', $title, $e) ? sprintf('%02d/%s', (int) $e[1], $e[2]) : null;

        return ['orgao' => $orgao, 'municipio' => $municipio, 'uf' => $uf, 'edital' => $edital];
    }
}
