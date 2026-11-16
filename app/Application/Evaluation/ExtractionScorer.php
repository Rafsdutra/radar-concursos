<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Application\Collection\DTO\RawCargo;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Concursos\Fingerprint;
use App\Domain\Normalization\TextNormalizer;

/**
 * Compara uma leitura com o gabarito.
 *
 * Cargos casam pelo nome normalizado; se não houver nome igual, por nome contido único (a leitura
 * cortou ou completou o nome) — e o campo "nome" registra se o nome mostrado é o do edital. Cada
 * campo preenchido no gabarito vale um ponto: cargo não
 * encontrado erra todos os seus campos. Só com cadastro reserva, "0 vagas" e "vagas não
 * informadas" são a mesma coisa. O salário comparado é o que o sistema mostra (base, ou o total
 * quando não há base).
 */
final class ExtractionScorer
{
    public static function score(ExpectedEdital $expected, Reading $reading, string $label = ''): Score
    {
        $read = [];
        foreach ($reading->cargos as $cargo) {
            $key = TextNormalizer::normalize($cargo->nome);
            if ($key !== GenericCargo::KEY) {
                $read[$key] = $cargo;
            }
        }

        $fields = [];
        $misses = [];
        $found = 0;
        $used = [];
        $add = static function (string $field, bool $right, string $miss) use (&$fields, &$misses): void {
            $fields[$field] ??= [0, 0];
            $fields[$field][1]++;
            if ($right) {
                $fields[$field][0]++;
            } elseif (count($misses) < 12) {
                $misses[] = $miss;
            }
        };

        foreach ($expected->cargos as $gold) {
            $goldKey = TextNormalizer::normalize($gold->nome);
            $key = self::match($goldKey, $read, $used);
            $cargo = $key === null ? null : $read[$key];
            if ($key !== null) {
                $used[$key] = true;
                $found++;
            } elseif (count($misses) < 12) {
                $misses[] = "{$label}: cargo não encontrado: {$gold->nome}";
            }
            $where = "{$label} · {$gold->nome}";

            // Achar o cargo por nome contido conta como encontrado; mostrar o nome certo é outro ponto.
            if ($key !== null) {
                $add('nome', $key === $goldKey, "{$where}: nome lido \"{$cargo?->nome}\"");
            }

            if ($gold->vagas !== null || $gold->cadastroReserva) {
                $want = $gold->vagas ?? 0;
                $got = $cargo === null ? null : ($cargo->vagas ?? ($cargo->cadastroReserva ? 0 : null));
                $add('vagas', $cargo !== null && $got === $want, "{$where}: vagas {$want}, leu " . json_encode($got));
            }
            if ($gold->escolaridade !== null) {
                $add('escolaridade', $cargo?->escolaridade === $gold->escolaridade, "{$where}: escolaridade {$gold->escolaridade->value}, leu " . json_encode($cargo?->escolaridade?->value));
            }
            if ($gold->salario !== null) {
                $got = self::salary($cargo);
                $add('salario', $got === $gold->salario, "{$where}: salário {$gold->salario}, leu " . json_encode($got));
            }
            if ($gold->jornada !== null) {
                $got = $cargo?->jornada;
                $add('jornada', $got !== null && self::hours($got) === self::hours($gold->jornada), "{$where}: jornada {$gold->jornada}, leu " . json_encode($got));
            }
        }

        $edital = [
            'numero_edital' => [$expected->numeroEdital, $reading->numeroEdital, static fn(?string $v) => Fingerprint::normalizeEdital($v)],
            'inscricao_inicio' => [$expected->inscricaoInicio, $reading->inscricaoInicio?->toDateString(), null],
            'inscricao_fim' => [$expected->inscricaoFim, $reading->inscricaoFim?->toDateString(), null],
            'data_prova' => [$expected->dataProva, $reading->dataProva?->toDateString(), null],
            'taxa_min' => [$expected->taxaMin, $reading->taxaMin, null],
            'taxa_max' => [$expected->taxaMax, $reading->taxaMax, null],
        ];
        foreach ($edital as $field => [$want, $got, $normalize]) {
            if ($want !== null) {
                $right = $normalize !== null ? $normalize((string) $want) === $normalize($got === null ? null : (string) $got) : $want === $got;
                $add($field, $right, "{$label}: {$field} " . json_encode($want) . ', leu ' . json_encode($got));
            }
        }

        return new Score(count($expected->cargos), $found, count($read), $fields, $reading->conflicts, $misses);
    }

    /**
     * @param  array<string, RawCargo>  $read
     * @param  array<string, true>  $used
     */
    private static function match(string $key, array $read, array $used): ?string
    {
        if (isset($read[$key]) && ! isset($used[$key])) {
            return $key;
        }
        $candidates = array_filter(
            array_keys($read),
            static fn(string $k) => ! isset($used[$k]) && $k !== '' && (str_contains($k, $key) || str_contains($key, $k)),
        );

        return count($candidates) === 1 ? reset($candidates) : null;
    }

    private static function salary(?RawCargo $cargo): ?int
    {
        return $cargo->salario->base ?? $cargo?->salario?->total;
    }

    /** "40 horas semanais", "40h", "40 h/s" → "40"; "20h/30h" → "20/30". */
    private static function hours(string $jornada): string
    {
        preg_match_all('/\d+/', $jornada, $m);

        return implode('/', $m[0]);
    }
}
