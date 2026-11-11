<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Categorias de notificação que o usuário configura (canal × tipo × frequência).
 */
enum NotificationType: string
{
    use HasValues;

    case NovoConcurso = 'novo_concurso';
    case EditalPublicado = 'edital_publicado';
    case InscricoesAbertas = 'inscricoes_abertas';
    case PrazoInscricao = 'prazo_inscricao';
    case AlteracaoFavorito = 'alteracao_favorito';
    case ProvaProxima = 'prova_proxima';
    case FalhaFonte = 'falha_fonte';

    public function label(): string
    {
        return match ($this) {
            self::NovoConcurso => 'Novo concurso compatível',
            self::EditalPublicado => 'Previsto publicou edital',
            self::InscricoesAbertas => 'Inscrições abertas',
            self::PrazoInscricao => 'Prazo de inscrição terminando',
            self::AlteracaoFavorito => 'Alteração em favorito',
            self::ProvaProxima => 'Prova se aproximando',
            self::FalhaFonte => 'Falha em fonte (admin)',
        };
    }

    public function adminOnly(): bool
    {
        return $this === self::FalhaFonte;
    }
}
