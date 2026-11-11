<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Eventos de domínio gravados em concurso_events (linha do tempo do concurso).
 */
enum ConcursoEventType: string
{
    use HasValues;

    case Descoberto = 'descoberto';
    case StatusAlterado = 'status_alterado';
    case EditalPublicado = 'edital_publicado';
    case InscricoesAbertas = 'inscricoes_abertas';
    case DatasInscricaoAlteradas = 'datas_inscricao_alteradas';
    case DataProvaAlterada = 'data_prova_alterada';
    case SalarioAlterado = 'salario_alterado';
    case VagasAlteradas = 'vagas_alteradas';
    case Retificacao = 'retificacao';
    case NovaFonte = 'nova_fonte';

    public function label(): string
    {
        return match ($this) {
            self::Descoberto => 'Concurso descoberto',
            self::StatusAlterado => 'Status alterado',
            self::EditalPublicado => 'Edital publicado',
            self::InscricoesAbertas => 'Inscrições abertas',
            self::DatasInscricaoAlteradas => 'Datas de inscrição alteradas',
            self::DataProvaAlterada => 'Data da prova alterada',
            self::SalarioAlterado => 'Remuneração alterada',
            self::VagasAlteradas => 'Vagas alteradas',
            self::Retificacao => 'Retificação publicada',
            self::NovaFonte => 'Encontrado em nova fonte',
        };
    }

    /** Mudança relevante o bastante para alertar quem favoritou. */
    public function isRelevantChange(): bool
    {
        return $this !== self::Descoberto && $this !== self::NovaFonte;
    }
}
