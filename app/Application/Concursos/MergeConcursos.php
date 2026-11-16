<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Application\Contracts\CountCache;
use App\Application\Contracts\TransactionRunner;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Enums\DataAuthority;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\ConcursoSource;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Caso de uso: juntar um concurso duplicado ($absorb) no que fica ($keep).
 *
 * Fontes, documentos, eventos, sugestões da IA e o acompanhamento dos usuários passam para o
 * que fica; cargos que ele ainda não tem também. Campos: vale o de maior autoridade
 * (fonte < edital < manual); empate fica com o que já estava, e campo vazio é preenchido.
 * Não gera eventos (os alertas já saíram por um dos dois); grava uma versão nova.
 */
final readonly class MergeConcursos
{
    /** Campos de dado (os de classificação são recalculados). */
    private const array FIELDS = [
        'banca_id', 'municipio_id', 'numero_edital', 'ano', 'url_edital', 'url_inscricao', 'url_pagina', 'resumo',
        'inscricao_inicio', 'inscricao_fim', 'data_prova', 'taxa_min_centavos', 'taxa_max_centavos', 'vagas_total',
        'salario_faixa_min', 'salario_faixa_max',
    ];

    public function __construct(
        private ConcursoClassifier $classifier,
        private ChangeRecorder $changes,
        private TransactionRunner $transactions,
        private CountCache $counts,
        private ClockInterface $clock,
    ) {}

    public function __invoke(int $keepId, int $absorbId): Concurso
    {
        if ($keepId === $absorbId) {
            throw new BusinessRuleViolation('Um concurso não pode ser juntado com ele mesmo.');
        }

        $merged = $this->transactions->run(function () use ($keepId, $absorbId): Concurso {
            $keep = Concurso::query()->lockForUpdate()->findOrFail($keepId);
            $absorb = Concurso::query()->lockForUpdate()->findOrFail($absorbId);
            if ($keep->tipo !== $absorb->tipo) {
                throw new BusinessRuleViolation("Tipos diferentes ({$keep->tipo} × {$absorb->tipo}): não são o mesmo concurso.");
            }

            $this->mergeFields($keep, $absorb);
            $this->moveCargos($keep, $absorb);
            $this->moveRelated($keep, $absorb);

            $absorb->delete();
            $keep->save();
            $keep->unsetRelation('cargos');
            $this->classifier->classify($keep);
            $keep->save();
            $this->changes->record($keep, null, CarbonImmutable::instance($this->clock->now()));

            return $keep;
        });
        $this->counts->bump(CountCache::CONCURSOS);

        return $merged;
    }

    private function mergeFields(Concurso $keep, Concurso $absorb): void
    {
        /** @var array<string, int> $keepStamps */
        $keepStamps = (array) ($keep->field_authority ?? []);
        /** @var array<string, int> $absorbStamps */
        $absorbStamps = (array) ($absorb->field_authority ?? []);

        foreach (self::FIELDS as $field) {
            $value = $absorb->getAttribute($field);
            if ($value === null) {
                continue;
            }
            $theirs = $absorbStamps[$field] ?? DataAuthority::Fonte->value;
            $ours = $keepStamps[$field] ?? DataAuthority::Fonte->value;
            if ($keep->getAttribute($field) === null || $theirs > $ours) {
                $keep->setAttribute($field, $value);
                if ($theirs > DataAuthority::Fonte->value) {
                    $keepStamps[$field] = max($ours, $theirs);
                }
            }
        }
        $keep->field_authority = $keepStamps;
        $keep->confianca = (string) max((float) $keep->confianca, (float) $absorb->confianca);
        $keep->first_seen_at = $keep->first_seen_at->min($absorb->first_seen_at);
        if ($absorb->status->value !== $keep->status->value && $keep->status->canTransitionTo($absorb->status)) {
            $keep->status = $absorb->status;
            $keep->status_changed_at = $absorb->status_changed_at;
        }
    }

    private function moveCargos(Concurso $keep, Concurso $absorb): void
    {
        $placeholder = TextNormalizer::normalize(CargoSynchronizer::PLACEHOLDER);
        $existing = Cargo::query()->where('concurso_id', $keep->id)->pluck('nome_normalizado')->all();
        $incoming = Cargo::query()->where('concurso_id', $absorb->id)->get();
        $realIncoming = $incoming->filter(fn(Cargo $c) => $c->nome_normalizado !== $placeholder);

        // Cargo genérico some quando o outro lado traz os cargos de verdade.
        if ($realIncoming->isNotEmpty() && $existing === [$placeholder]) {
            Cargo::query()->where('concurso_id', $keep->id)->where('nome_normalizado', $placeholder)->delete();
            $existing = [];
        }
        $toMove = $existing === [] ? $incoming : $realIncoming;
        foreach ($toMove as $cargo) {
            if (! in_array($cargo->nome_normalizado, $existing, true)) {
                $cargo->concurso_id = $keep->id;
                $cargo->save();
                $existing[] = $cargo->nome_normalizado;
            }
        }
    }

    private function moveRelated(Concurso $keep, Concurso $absorb): void
    {
        ConcursoSource::query()->where('concurso_id', $absorb->id)->update(['concurso_id' => $keep->id]);
        ConcursoEvent::query()->where('concurso_id', $absorb->id)->update(['concurso_id' => $keep->id]);
        ExtractionSuggestion::query()->where('concurso_id', $absorb->id)->update(['concurso_id' => $keep->id]);

        $keepUrls = Document::query()->where('concurso_id', $keep->id)->pluck('url')->all();
        Document::query()->where('concurso_id', $absorb->id)->whereNotIn('url', $keepUrls)->update(['concurso_id' => $keep->id]);

        // Acompanhamento: quem seguia só o duplicado passa a seguir o que fica; quem seguia os
        // dois fica com a marcação mais forte (favorito e anotações não se perdem).
        foreach (UserConcurso::query()->where('concurso_id', $absorb->id)->get() as $theirs) {
            $ours = UserConcurso::query()->where('concurso_id', $keep->id)->where('user_id', $theirs->user_id)->first();
            if ($ours === null) {
                $theirs->concurso_id = $keep->id;
                $theirs->save();

                continue;
            }
            $ours->favorito = $ours->favorito || $theirs->favorito;
            $ours->status_pessoal ??= $theirs->status_pessoal;
            $ours->anotacoes = trim(implode("\n\n", array_filter([$ours->anotacoes, $theirs->anotacoes]))) ?: null;
            $ours->save();
        }
    }
}
