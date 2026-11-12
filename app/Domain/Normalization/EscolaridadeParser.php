<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

use App\Domain\Enums\Escolaridade;

/**
 * Mapeia descrições de escolaridade ("ensino médio completo", "nível médio/técnico",
 * "graduação em qualquer área") para o enum, e infere o nível pelo nome do cargo.
 */
final class EscolaridadeParser
{
    private const array SUPERIOR_CARGOS = [
        'analista', 'advogado', 'procurador', 'contador', 'auditor', 'engenheiro', 'arquiteto', 'medico',
        'enfermeiro', 'psicologo', 'assistente social', 'nutricionista', 'farmaceutico', 'fisioterapeuta',
        'fonoaudiologo', 'odontologo', 'cirurgiao', 'dentista', 'veterinario', 'biologo', 'biomedico',
        'terapeuta ocupacional', 'professor', 'pedagogo', 'economista', 'administrador', 'bibliotecario',
        'jornalista', 'geologo', 'quimico', 'estatistico', 'delegado', 'juiz', 'promotor', 'defensor',
        'perito', 'controlador interno', 'especialista', 'cientista', 'desenvolvedor', 'educador fisico',
        'agronomo', 'zootecnista', 'sociologo', 'historiador', 'musicoterapeuta', 'oficial de chancelaria',
    ];

    public static function parse(?string $text): ?Escolaridade
    {
        $t = TextNormalizer::normalize($text);
        if ($t === '') {
            return null;
        }

        return match (true) {
            (bool) preg_match('/superior|graduac|graduad|bacharel|licenciatur|pos-?graduac|tecnolog[oi]/', $t) => Escolaridade::Superior,
            (bool) preg_match('/tecnic[oa]\b|profissionalizante/', $t) => Escolaridade::Tecnico,
            (bool) preg_match('/medio|2o grau|segundo grau|magisterio/', $t) => Escolaridade::Medio,
            (bool) preg_match('/fundamental|alfabetizad|1o grau|primeiro grau|elementar/', $t) => Escolaridade::Fundamental,
            default => null,
        };
    }

    /**
     * Todos os níveis citados num texto como "Fundamental / Médio / Técnico / Superior".
     *
     * @return list<Escolaridade>
     */
    public static function parseMany(?string $text): array
    {
        $t = TextNormalizer::normalize($text);
        $found = [];
        if (preg_match('/fundamental|alfabetizad/', $t)) {
            $found[] = Escolaridade::Fundamental;
        }
        if (preg_match('/medio|magisterio/', $t)) {
            $found[] = Escolaridade::Medio;
        }
        if (preg_match('/tecnic/', $t)) {
            $found[] = Escolaridade::Tecnico;
        }
        if (preg_match('/superior|graduac|bacharel|licenciatur/', $t)) {
            $found[] = Escolaridade::Superior;
        }

        return $found;
    }

    /** Ofícios tipicamente de nível fundamental. */
    private const string FUNDAMENTAL_CARGOS = '/^(motorista|pedreir|servente|merendeir|gari\b|operari|operador de (maquina|motoniveladora|retroescavadeira|trator|pa carregadeira|rolo)'
        . '|auxiliar de servicos gerais|agente de servicos gerais|auxiliar operacional|servicos gerais|vigia|vigilante patrimonial|zelador|jardineir'
        . '|cozinheir|copeir|coveir|lavadeir|faxineir|auxiliar de limpeza|calceteir|carpinteir|pintor|soldador|borracheir|lubrificador|mecanico'
        . '|eletricista|encanador|marceneir|serralheir|ajudante|trabalhador bracal|bracal|roçador|rocador|auxiliar de manutencao|guarda de endemias|contínuo|continuo)/';

    /** Heurística pelo nome do cargo. Retorna null quando não dá para saber. */
    public static function inferFromCargo(string $cargo): ?Escolaridade
    {
        $t = TextNormalizer::normalize($cargo);

        if (preg_match(self::FUNDAMENTAL_CARGOS, $t)) {
            return Escolaridade::Fundamental;
        }

        if (preg_match('/^tecnico\b|\btecnico (em|de|do|da)\b/', $t)) {
            return Escolaridade::Tecnico;
        }

        foreach (self::SUPERIOR_CARGOS as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '/', $t)) {
                return Escolaridade::Superior;
            }
        }

        return null;
    }
}
