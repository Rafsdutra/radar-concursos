<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters;

use App\Application\Collection\Contracts\SourceAdapter;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\DTO\SourceHealth;
use App\Application\Collection\Exceptions\SkipItemException;
use App\Application\Collection\Exceptions\SourceException;
use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\FederalUfLocator;
use App\Domain\Normalization\OrgaoClassifier;
use App\Domain\Normalization\TextNormalizer;
use App\Infrastructure\Sources\Extraction\GazetteText;
use App\Infrastructure\Sources\Extraction\NewsTextExtractor;
use App\Infrastructure\Sources\Http\InlabsSettings;
use App\Infrastructure\Sources\Http\PoliteHttpClient;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Psr\Clock\ClockInterface;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Diário Oficial da União pelo INLabs (Imprensa Nacional), o canal oficial de dados abertos do DOU:
 * o site in.gov.br proíbe robôs no robots.txt, o INLabs oferece as edições completas em XML para
 * download automatizado, com conta gratuita (INLABS_EMAIL/INLABS_PASSWORD no .env).
 *
 * Fluxo (como no script oficial github.com/Imprensa-Nacional/inlabs): POST /logar.php (email,
 * password) → cookie inlabs_session_cookie; GET /index.php?p=AAAA-MM-DD&dl=AAAA-MM-DD-DO3.zip com o
 * cookie e o cabeçalho "origem". 404 = edição ainda não publicada (fim de semana, extra que não saiu).
 * Cada zip tem um XML por matéria (<article artType artCategory pubName pubDate pdfPage idMateria>,
 * com <Identifica> e <Texto> em HTML).
 *
 * Entram: editais de abertura de concurso/seleção (Seção 3) e portarias que autorizam concurso
 * (Seção 1), de órgãos das UFs monitoradas ou nacionais (FederalUfLocator). Cada zip é baixado uma
 * vez (marcado no cache depois de lido por inteiro); o detalhe vem do próprio XML, sem requisição.
 */
class DiarioOficialUniaoAdapter implements SourceAdapter
{
    private const string ORIGEM = '736372697074';

    private const string AUTORIZACAO = '/autoriza\w*\s+(?:a\s+)?realiza[çc][ãa]o\s+de\s+concurso\s+p[úu]blico/iu';

    /** Primeiro nível da hierarquia do DOU que não é o órgão do concurso. */
    private const string GENERICO = '/^(ministerio (?!publico)|presidencia|poder |justica |entidades |atos do|orgaos |secretaria-geral)/';

    private ?string $cookie = null;

    /** A sessão já se mostrou válida nesta coleta (um zip baixado ou login renovado). */
    private bool $sessionVerified = false;

    /** @param  array<string, mixed>  $config */
    public function __construct(
        protected readonly Source $source,
        protected readonly PoliteHttpClient $http,
        protected readonly NewsTextExtractor $extractor,
        protected readonly ClockInterface $clock,
        protected readonly InlabsSettings $inlabs,
        protected readonly Cache $cache,
        protected readonly array $config = [],
    ) {}

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $this->assertConfigured();
        $secoes = array_map('strval', (array) ($this->config['secoes'] ?? ['DO1', 'DO3', 'DO1E', 'DO3E']));
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $dias = (int) ($this->config['dias_retroativos'] ?? 1);

        for ($d = $dias; $d >= 0; $d--) {
            $date = $today->subDays($d)->toDateString();
            foreach ($secoes as $secao) {
                $doneKey = "dou:zip:{$date}:{$secao}";
                if ($this->cache->has($doneKey) && ! ($this->config['force'] ?? false)) {
                    continue;
                }
                $zip = $this->downloadZip($date, $secao);
                if ($zip === null) {
                    continue;
                }
                yield from $this->parseZip($zip);
                $this->cache->put($doneKey, true, 10 * 86400);
            }
        }
    }

    /**
     * Matérias relevantes de um zip do INLabs.
     *
     * @return list<RawItem>
     */
    public function parseZip(string $bytes): array
    {
        $path = sys_get_temp_dir() . '/dou-' . bin2hex(random_bytes(12)) . '.zip';
        try {
            if (file_put_contents($path, $bytes) === false) {
                throw new SourceException('Não foi possível gravar o zip do DOU em arquivo temporário');
            }
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                throw new SourceException('Zip do DOU inválido');
            }
            $items = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (! str_ends_with(mb_strtolower($name), '.xml')) {
                    continue;
                }
                $xml = $zip->getFromIndex($i);
                if (is_string($xml)) {
                    array_push($items, ...$this->parseXml($xml));
                }
            }
            $zip->close();

            return $items;
        } finally {
            @unlink($path);
        }
    }

    /** @return list<RawItem> */
    public function parseXml(string $xml): array
    {
        try {
            $doc = new SimpleXMLElement($xml, LIBXML_NOCDATA | LIBXML_NONET);
        } catch (Throwable) {
            return [];
        }

        $items = [];
        foreach ($doc->xpath('//article') ?: [] as $article) {
            $item = $this->toItem($article);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $texto = (string) ($item->meta['texto'] ?? '');
        $identifica = (string) ($item->meta['identifica'] ?? '');
        $orgao = (string) ($item->meta['orgao'] ?? '');
        if ($texto === '' || $orgao === '') {
            throw new SkipItemException('Matéria do DOU sem texto ou órgão');
        }

        $date = isset($item->meta['pub_date']) ? CarbonImmutable::parse((string) $item->meta['pub_date']) : CarbonImmutable::instance($this->clock->now())->startOfDay();
        $news = $this->extractor->extract(GazetteText::blocks($identifica . "\n" . $texto), $date);
        $autorizacao = ($item->meta['tipo_materia'] ?? null) === 'autorizacao';
        $tipo = TitleSignals::tipo($identifica . ' ' . mb_substr($texto, 0, 3000));

        return new RawConcurso(
            url: $item->url,
            titulo: ($tipo === TitleSignals::TIPO_SELETIVO ? 'Processo seletivo' : 'Concurso público') . " — {$orgao}",
            orgaoNome: $orgao,
            uf: $item->uf,
            esfera: OrgaoClassifier::esfera($orgao) ?? Esfera::Federal,
            statusHint: $autorizacao ? ConcursoStatus::Autorizado : ConcursoStatus::EditalPublicado,
            tipo: $tipo,
            numeroEdital: $autorizacao ? null : (GazetteText::numeroEdital($identifica, $date->year) ?? $news->numeroEdital),
            ano: $date->year,
            inscricaoInicio: $news->inscricaoInicio,
            inscricaoFim: $news->inscricaoFim,
            dataProva: $news->dataProva,
            taxaMin: $news->taxaMin,
            taxaMax: $news->taxaMax,
            salarioFaixa: $news->salarioFaixa,
            escolaridades: $news->escolaridades,
            cargos: $autorizacao ? [] : $news->cargos,
            resumo: $identifica !== '' ? $identifica : null,
            texto: $news->text,
            publishedAt: $date,
            confianca: 0.6,
            externalId: $item->externalId,
        );
    }

    public function health(): SourceHealth
    {
        if (! $this->inlabs->configured()) {
            return SourceHealth::fail('Credenciais do INLabs não configuradas (INLABS_EMAIL/INLABS_PASSWORD no .env)');
        }
        $start = microtime(true);
        try {
            $this->login();
        } catch (Throwable $e) {
            return SourceHealth::fail($e->getMessage());
        }

        return SourceHealth::ok(latencyMs: (int) ((microtime(true) - $start) * 1000));
    }

    private function toItem(SimpleXMLElement $article): ?RawItem
    {
        $attr = static fn(string $name): string => trim((string) ($article[$name] ?? ''));
        $body = $article->body ?? $article;
        $identifica = GazetteText::plain((string) ($body->Identifica ?? ''));
        $texto = GazetteText::plain((string) ($body->Texto ?? ''));
        $categoria = $attr('artCategory');
        $secao = mb_strtoupper($attr('pubName'));

        if (str_starts_with($secao, 'DO1') && preg_match(self::AUTORIZACAO, $texto) === 1) {
            $orgao = self::orgaoAutorizado($texto);
            $kind = 'autorizacao';
        } elseif (GazetteText::isAbertura($identifica, $texto)) {
            $orgao = self::orgaoDaCategoria($categoria);
            $kind = 'abertura';
        } else {
            return null;
        }
        if ($orgao === null) {
            return null;
        }

        $ufs = array_map('mb_strtoupper', array_map('strval', (array) ($this->config['ufs'] ?? ['PR', 'SC', 'RS', 'MA'])));
        $where = FederalUfLocator::locate($kind === 'autorizacao' ? $orgao : $categoria, $texto, $ufs);
        if ($where === null) {
            return null;
        }

        $id = $attr('idMateria') !== '' ? $attr('idMateria') : $attr('id');
        $pubDate = self::isoDate($attr('pubDate'));
        $pdfPage = $attr('pdfPage');
        $url = ($pdfPage !== '' ? $pdfPage : 'https://www.in.gov.br/leiturajornal?data=' . $attr('pubDate') . '&secao=' . mb_strtolower($secao)) . '#materia-' . $id;

        return new RawItem(
            url: $url,
            title: $identifica !== '' ? $identifica : $attr('name'),
            externalId: 'dou:' . $id,
            uf: $where['uf'],
            meta: [
                'tipo_materia' => $kind,
                'orgao' => $orgao,
                'categoria' => $categoria,
                'secao' => $secao,
                'tipo_ato' => $attr('artType'),
                'pub_date' => $pubDate,
                'nacional' => $where['nacional'],
                'identifica' => $identifica,
                'texto' => $texto,
            ],
        );
    }

    /**
     * O zip da edição, ou null se ela não saiu. Edição inexistente (fim de semana, extra que não saiu)
     * vem como 404 ou como a página inicial do INLabs (HTML), igual à de sessão expirada. Para separar
     * os dois casos, o primeiro HTML da coleta renova o login e tenta de novo: com a sessão comprovada
     * (um zip baixado ou um login recém-feito), HTML quer dizer que a edição não existe.
     */
    private function downloadZip(string $date, string $secao): ?string
    {
        $url = $this->baseUrl() . "/index.php?p={$date}&dl={$date}-{$secao}.zip";
        $body = $this->fetchZip($url);
        if ($body !== null && ! str_starts_with($body, 'PK') && ! $this->sessionVerified) {
            $this->cookie = null;
            $body = $this->fetchZip($url);
        }
        if ($body === null) {
            return null;
        }
        $this->sessionVerified = true;

        return str_starts_with($body, 'PK') ? $body : null;
    }

    private function fetchZip(string $url): ?string
    {
        return $this->http->download($url, ['Cookie' => 'inlabs_session_cookie=' . $this->login(), 'origem' => self::ORIGEM], timeout: 300)?->body;
    }

    private function login(): string
    {
        if ($this->cookie !== null) {
            return $this->cookie;
        }
        $this->assertConfigured();
        $result = $this->http->postForm($this->baseUrl() . '/logar.php', [
            'email' => (string) $this->inlabs->email,
            'password' => (string) $this->inlabs->password,
        ]);
        $cookie = $result->cookies['inlabs_session_cookie'] ?? '';
        if ($cookie === '') {
            throw new SourceException('Login no INLabs falhou: confira INLABS_EMAIL/INLABS_PASSWORD');
        }

        return $this->cookie = $cookie;
    }

    private function assertConfigured(): void
    {
        if (! $this->inlabs->configured()) {
            throw new SourceException('Credenciais do INLabs não configuradas (INLABS_EMAIL/INLABS_PASSWORD no .env)');
        }
    }

    /** "Ministério da Educação/Universidade Federal do Paraná/Pró-Reitoria..." → "Universidade Federal do Paraná". */
    public static function orgaoDaCategoria(string $categoria): ?string
    {
        // "S/A" é parte do nome ("Empresa de Trens Urbanos de Porto Alegre S/A"), não um nível da hierarquia.
        $categoria = (string) preg_replace('/\bS\s*\/\s*A\b/u', 'S.A.', $categoria);
        $parts = array_values(array_filter(array_map('trim', explode('/', $categoria)), static fn(string $p) => $p !== ''));
        foreach ($parts as $i => $part) {
            if ($i < count($parts) - 1 && preg_match(self::GENERICO, TextNormalizer::normalize($part)) === 1) {
                continue;
            }

            return $part;
        }

        return null;
    }

    /** Portaria do MGI: "...concurso público ... do quadro de pessoal da Agência Nacional de Proteção de Dados - ANPD". */
    public static function orgaoAutorizado(string $texto): ?string
    {
        $re = '/quadro\s+(?:de\s+pessoal\s+)?(?:permanente\s+)?d[oa]s?\s+(\p{Lu}[\p{L}\s\-]+?)(?:\s+-\s+\p{Lu}{2,}|\s*,|\s*\.|\s*;|\s+(?:observad|conforme|nos\s+termos))/u';
        if (preg_match($re, $texto, $m) === 1) {
            return trim($m[1]);
        }

        return null;
    }

    /** "19/11/2026" → "2026-11-19". */
    private static function isoDate(string $date): ?string
    {
        return preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date, $m) === 1 ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }

    private function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? $this->source->base_url ?? 'https://inlabs.in.gov.br'), '/');
    }
}
