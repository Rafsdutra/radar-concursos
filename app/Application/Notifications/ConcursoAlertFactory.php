<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\NotificationType;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use Carbon\CarbonInterface;

/** Monta o texto dos alertas de concurso (pt-BR, curto o bastante para o push). */
final class ConcursoAlertFactory
{
    private const int MAX_CARGOS = 3;

    /**
     * @param  list<Cargo>  $cargosCompativeis
     * @param  bool  $aConfirmar  nenhum cargo passa ainda: falta salário ou formação (perfil com "incluir a confirmar")
     */
    public function forEvent(ConcursoEvent $event, Concurso $concurso, NotificationType $type, array $cargosCompativeis = [], bool $aConfirmar = false): AlertMessage
    {
        $orgao = $concurso->orgao->nome;
        $prioritario = $aConfirmar ? null : $this->prioritario($cargosCompativeis);

        [$title, $body] = match ($type) {
            NotificationType::NovoConcurso => [
                self::novoTitle($concurso->status, $aConfirmar ? 'a confirmar' : $prioritario) . ": {$orgao}",
                $this->join([
                    // A manchete diz do que é a notícia (abertura, resultado, prova marcada...).
                    self::manchete($event, $concurso),
                    $aConfirmar ? null : $this->cargosText($cargosCompativeis),
                    $aConfirmar ? 'salário e formação dos cargos ainda não confirmados' : null,
                    $this->salario($cargosCompativeis),
                    $this->prazo($concurso->inscricao_fim),
                    $this->local($concurso),
                ]),
            ],
            NotificationType::EditalPublicado => [
                "Edital publicado: {$orgao}",
                $this->join([$concurso->titulo, $this->prazo($concurso->inscricao_fim)]),
            ],
            NotificationType::InscricoesAbertas => [
                "Inscrições abertas: {$orgao}",
                $this->join([$concurso->titulo, $this->prazo($concurso->inscricao_fim)]),
            ],
            default => [
                $event->type->label() . ": {$orgao}",
                $this->join([$concurso->titulo, $this->change($event)]),
            ],
        };

        return new AlertMessage(
            type: $type,
            reference: "event:{$event->id}",
            title: $title,
            body: $body,
            path: "/concursos/{$concurso->id}",
            concursoId: $concurso->id,
            eventId: $event->id,
            prioritario: $prioritario !== null,
        );
    }

    public function deadline(Concurso $concurso, int $dias): AlertMessage
    {
        $quando = match ($dias) {
            0 => 'terminam hoje',
            1 => 'terminam amanhã',
            default => "terminam em {$dias} dias",
        };

        return new AlertMessage(
            type: NotificationType::PrazoInscricao,
            reference: "prazo:{$concurso->id}:{$concurso->inscricao_fim?->toDateString()}:{$dias}",
            title: "Inscrições {$quando}: {$concurso->orgao->nome}",
            body: $this->join([$concurso->titulo, $this->prazo($concurso->inscricao_fim)]),
            path: "/concursos/{$concurso->id}",
            concursoId: $concurso->id,
        );
    }

    public function exam(Concurso $concurso, int $dias): AlertMessage
    {
        $quando = match ($dias) {
            0 => 'é hoje',
            1 => 'é amanhã',
            default => "em {$dias} dias",
        };

        return new AlertMessage(
            type: NotificationType::ProvaProxima,
            reference: "prova:{$concurso->id}:{$concurso->data_prova?->toDateString()}:{$dias}",
            title: "Prova {$quando}: {$concurso->orgao->nome}",
            body: $this->join([$concurso->titulo, $concurso->data_prova === null ? null : 'Prova em ' . $concurso->data_prova->format('d/m/Y')]),
            path: "/concursos/{$concurso->id}",
            concursoId: $concurso->id,
        );
    }

    /**
     * Concurso que o radar acabou de descobrir: "novo" só se ainda dá para participar. Os que
     * chegam por notícia de etapa posterior (resultado, prova marcada) dizem em que pé estão.
     */
    private static function novoTitle(?ConcursoStatus $status, ?string $tag): string
    {
        $base = match ($status) {
            ConcursoStatus::Previsto => 'Concurso previsto',
            ConcursoStatus::Autorizado => 'Concurso autorizado',
            ConcursoStatus::BancaDefinida => 'Concurso com banca definida',
            ConcursoStatus::InscricoesEncerradas => 'Concurso com inscrições encerradas',
            ConcursoStatus::ProvasRealizadas, ConcursoStatus::Homologado => 'Concurso em andamento',
            ConcursoStatus::Suspenso => 'Concurso suspenso',
            ConcursoStatus::Cancelado => 'Concurso cancelado',
            default => 'Novo concurso',
        };

        return $tag === null ? $base : "{$base} ({$tag})";
    }

    /**
     * Título do concurso (de início, a manchete da notícia que o trouxe; depois, o corrigido). O
     * guardado no evento só vale se o concurso não tiver título.
     */
    private static function manchete(ConcursoEvent $event, Concurso $concurso): ?string
    {
        $titulo = trim((string) $concurso->titulo) ?: trim((string) ($event->payload['titulo'] ?? ''));

        return $titulo === '' ? null : $titulo;
    }

    /** @param  list<Cargo>  $cargos */
    private function prioritario(array $cargos): ?string
    {
        foreach ($cargos as $c) {
            if ($c->is_ti) {
                return 'TI';
            }
        }
        foreach ($cargos as $c) {
            if ($c->is_tec_enfermagem) {
                return 'Téc. Enfermagem';
            }
        }

        return null;
    }

    /** @param  list<Cargo>  $cargos */
    private function cargosText(array $cargos): ?string
    {
        if ($cargos === []) {
            return null;
        }
        $nomes = array_map(static fn(Cargo $c) => $c->nome, array_slice($cargos, 0, self::MAX_CARGOS));
        $resto = count($cargos) - count($nomes);

        return implode(', ', $nomes) . ($resto > 0 ? " e mais {$resto}" : '');
    }

    /** @param  list<Cargo>  $cargos */
    private function salario(array $cargos): ?string
    {
        $max = 0;
        foreach ($cargos as $c) {
            $max = max($max, (int) $c->remuneracao_total, (int) $c->salario_base, (int) $c->salario_max);
        }

        return $max > 0 ? 'até ' . self::money($max) : null;
    }

    private function prazo(?CarbonInterface $fim): ?string
    {
        return $fim === null ? null : 'inscrições até ' . $fim->format('d/m/Y');
    }

    private function local(Concurso $c): string
    {
        return $c->uf ?? 'Nacional';
    }

    private function change(ConcursoEvent $event): ?string
    {
        $p = $event->payload;

        return match ($event->type) {
            ConcursoEventType::StatusAlterado => self::fromTo(
                ConcursoStatus::tryFrom((string) ($p['de'] ?? ''))?->label(),
                ConcursoStatus::tryFrom((string) ($p['para'] ?? ''))?->label(),
            ),
            ConcursoEventType::DatasInscricaoAlteradas => self::fromTo(
                self::date($p['de']['fim'] ?? null),
                self::date($p['para']['fim'] ?? null),
                'fim das inscrições: ',
            ),
            ConcursoEventType::DataProvaAlterada => self::fromTo(self::date($p['de'] ?? null), self::date($p['para'] ?? null), 'prova: '),
            ConcursoEventType::VagasAlteradas => self::fromTo(
                isset($p['de']) ? (string) $p['de'] : null,
                isset($p['para']) ? (string) $p['para'] : null,
                'vagas: ',
            ),
            default => null,
        };
    }

    private static function fromTo(?string $de, ?string $para, string $prefix = ''): ?string
    {
        if ($para === null) {
            return null;
        }

        return $prefix . ($de === null ? $para : "{$de} → {$para}");
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            return null;
        }

        return "{$m[3]}/{$m[2]}/{$m[1]}";
    }

    /** @param  list<string|null>  $parts */
    private function join(array $parts): string
    {
        return implode(' · ', array_filter($parts, static fn(?string $p) => $p !== null && $p !== ''));
    }

    private static function money(int $centavos): string
    {
        return 'R$ ' . number_format($centavos / 100, 2, ',', '.');
    }
}
