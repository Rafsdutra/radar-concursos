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

    /**
     * Quando vários eventos do mesmo concurso chegam juntos, o usuário recebe um alerta só: o do
     * tipo mais específico (menor número). Descobrir um concurso compatível diz mais que "o edital
     * saiu", que diz mais que "abriram as inscrições", que diz mais que "algo mudou".
     */
    public function precedence(): int
    {
        return match ($this) {
            self::NovoConcurso => 0,
            self::EditalPublicado => 1,
            self::InscricoesAbertas => 2,
            self::AlteracaoFavorito => 3,
            self::PrazoInscricao => 4,
            self::ProvaProxima => 5,
            self::FalhaFonte => 6,
        };
    }

    public function adminOnly(): bool
    {
        return $this === self::FalhaFonte;
    }
}
