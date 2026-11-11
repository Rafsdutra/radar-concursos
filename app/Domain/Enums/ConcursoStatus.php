<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Máquina de estados do concurso.
 *
 * Fluxo principal: previsto → autorizado → banca_definida → edital_publicado →
 * inscricoes_abertas → inscricoes_encerradas → provas_realizadas → homologado.
 * Fora do fluxo: suspenso (reversível) e cancelado (terminal).
 *
 * As fontes costumam descobrir um concurso já adiantado, então avançar pulando etapas
 * é permitido. Retroceder só vale em casos conhecidos: reabertura de inscrições após
 * prorrogação e retomada após suspensão.
 */
enum ConcursoStatus: string
{
    use HasValues;

    case Previsto = 'previsto';
    case Autorizado = 'autorizado';
    case BancaDefinida = 'banca_definida';
    case EditalPublicado = 'edital_publicado';
    case InscricoesAbertas = 'inscricoes_abertas';
    case InscricoesEncerradas = 'inscricoes_encerradas';
    case ProvasRealizadas = 'provas_realizadas';
    case Homologado = 'homologado';
    case Suspenso = 'suspenso';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Previsto => 'Previsto',
            self::Autorizado => 'Autorizado',
            self::BancaDefinida => 'Banca definida',
            self::EditalPublicado => 'Edital publicado',
            self::InscricoesAbertas => 'Inscrições abertas',
            self::InscricoesEncerradas => 'Inscrições encerradas',
            self::ProvasRealizadas => 'Provas realizadas',
            self::Homologado => 'Homologado',
            self::Suspenso => 'Suspenso',
            self::Cancelado => 'Cancelado',
        };
    }

    /** Posição no fluxo principal; null para estados fora do fluxo. */
    public function rank(): ?int
    {
        return match ($this) {
            self::Previsto => 0,
            self::Autorizado => 1,
            self::BancaDefinida => 2,
            self::EditalPublicado => 3,
            self::InscricoesAbertas => 4,
            self::InscricoesEncerradas => 5,
            self::ProvasRealizadas => 6,
            self::Homologado => 7,
            self::Suspenso, self::Cancelado => null,
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Homologado || $this === self::Cancelado;
    }

    /** Concurso ainda "vivo": deve ser reverificado diariamente. */
    public function isActive(): bool
    {
        return ! $this->isTerminal() && $this !== self::ProvasRealizadas;
    }

    public function canTransitionTo(self $to): bool
    {
        if ($to === $this) {
            return true;
        }

        if ($this->isTerminal()) {
            return false;
        }

        if ($to === self::Suspenso || $to === self::Cancelado) {
            return true;
        }

        // Saída de suspensão: retoma qualquer estado do fluxo.
        if ($this === self::Suspenso) {
            return true;
        }

        // Reabertura/prorrogação de inscrições.
        if ($this === self::InscricoesEncerradas && $to === self::InscricoesAbertas) {
            return true;
        }

        return (int) $to->rank() > (int) $this->rank();
    }

    /** @return list<self> */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), static fn(self $s): bool => $s->isActive()));
    }
}
