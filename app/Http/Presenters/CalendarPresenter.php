<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\Calendar\CalendarEvent;
use App\Models\Concurso;
use Carbon\CarbonImmutable;

/** Eventos do calendário para a página e o arquivo .ics de um concurso. */
final class CalendarPresenter
{
    /** @return array<string, mixed> */
    public function event(CalendarEvent $e): array
    {
        $c = $e->concurso;

        return [
            'date' => $e->date->toDateString(),
            'kind' => $e->kind,
            'label' => $e->label(),
            'concurso' => [
                'id' => $c->id,
                'orgao' => $c->orgao->nome,
                'titulo' => $c->titulo,
                'uf' => $c->uf,
                'municipio' => $c->municipio?->nome,
                'prioritario' => $c->has_ti || $c->has_tec_enfermagem,
            ],
        ];
    }

    /** iCalendar (RFC 5545) com as datas do concurso como eventos de dia inteiro. */
    public function ics(Concurso $c, string $url, CarbonImmutable $now): string
    {
        $events = [];
        foreach ([
            'inscricao_inicio' => ['Abertura das inscrições', $c->inscricao_inicio],
            'inscricao_fim' => ['Fim das inscrições', $c->inscricao_fim],
            'prova' => ['Prova', $c->data_prova],
        ] as $kind => [$label, $date]) {
            if ($date === null) {
                continue;
            }
            $day = CarbonImmutable::parse($date->toDateString());
            $events[] = implode("\r\n", [
                'BEGIN:VEVENT',
                'UID:' . "concurso-{$c->id}-{$kind}@radar-concursos",
                'DTSTAMP:' . $now->utc()->format('Ymd\THis\Z'),
                'DTSTART;VALUE=DATE:' . $day->format('Ymd'),
                'DTEND;VALUE=DATE:' . $day->addDay()->format('Ymd'),
                self::fold('SUMMARY:' . self::escape("{$label}: {$c->orgao->nome}")),
                self::fold('DESCRIPTION:' . self::escape($c->titulo . "\n" . $url)),
                self::fold('URL:' . $url),
                'END:VEVENT',
            ]);
        }

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Radar de Concursos//PT-BR',
            'CALSCALE:GREGORIAN',
            ...$events,
            'END:VCALENDAR',
        ]) . "\r\n";
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
    }

    /** Linhas de no máximo 75 octetos (continuação com espaço). */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            // Não corta no meio de um caractere UTF-8.
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }

        return $out . $line;
    }
}
