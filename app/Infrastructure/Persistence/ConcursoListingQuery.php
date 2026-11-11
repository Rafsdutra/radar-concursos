<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\ConcursoSearch;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\Formacao;
use App\Domain\Enums\SalarioCampo;
use App\Domain\Filtering\FilterCriteria;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Concurso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Consulta de concursos para a listagem.
 *
 * O filtro de interesse é aplicado POR CARGO, em SQL, espelhando App\Domain\Filtering\CargoFilter
 * (há um teste de paridade). Isso permite listar com qualquer perfil de filtro do usuário,
 * não só com os critérios globais gravados em cargos.filter_status.
 */
final class ConcursoListingQuery implements ConcursoSearch
{
    public const string MODE_MATCH = 'match';

    public const string MODE_UNKNOWN = 'unknown';

    /**
     * @param  array<string, mixed>  $filters  já validados (ver ConcursoFilterRequest)
     * @return Builder<Concurso>
     */
    public function build(array $filters, FilterCriteria $criteria, ?int $userId = null): Builder
    {
        $tab = (string) ($filters['tab'] ?? self::TAB_PADRAO);
        $query = Concurso::query();

        $cargoMode = match ($tab) {
            self::TAB_PADRAO => self::MODE_MATCH,
            self::TAB_DESCONHECIDO => self::MODE_UNKNOWN,
            default => null,
        };

        // Filtros de cargo da barra de filtros (combinados com o perfil na mesma linha de cargo)
        $cargoFilters = array_filter([
            'escolaridade' => $filters['escolaridade'] ?? null,
            'salario_min' => $filters['salario_min'] ?? null,
            'prioritarios' => $filters['prioritarios'] ?? null,
        ], static fn($v) => $v !== null && $v !== [] && $v !== false);

        if ($cargoMode !== null || $cargoFilters !== []) {
            $query->whereExists(function (QueryBuilder $q) use ($criteria, $cargoMode, $cargoFilters): void {
                $q->selectRaw('1')->from('cargos')->whereColumn('cargos.concurso_id', 'concursos.id');
                if ($cargoMode !== null) {
                    $this->applyCriteria($q, $criteria, $cargoMode);
                }
                $this->applyCargoFilters($q, $cargoFilters);
            });
        }

        if ($cargoMode === self::MODE_UNKNOWN) {
            // A aba "salário desconhecido" não repete o que já aparece na padrão.
            $query->whereNotExists(function (QueryBuilder $q) use ($criteria): void {
                $q->selectRaw('1')->from('cargos')->whereColumn('cargos.concurso_id', 'concursos.id');
                $this->applyCriteria($q, $criteria, self::MODE_MATCH);
            });
        }

        $this->applyConcursoFilters($query, $filters, $userId);
        $this->applySort($query, (string) ($filters['ordem'] ?? ''));

        return $query;
    }

    public function countByUf(array $filters, FilterCriteria $criteria, ?int $userId = null): array
    {
        return $this->build($filters, $criteria, $userId)
            ->reorder()
            ->select('concursos.uf', DB::raw('count(*) as total'))
            ->groupBy('concursos.uf')
            ->pluck('total', 'uf')
            ->map(fn($total) => (int) $total)
            ->all();
    }

    /**
     * Condições SQL equivalentes a CargoFilter::evaluate() para uma linha de `cargos`
     * (com acesso a `concursos` via subconsulta correlacionada).
     */
    public function applyCriteria(QueryBuilder $q, FilterCriteria $c, string $mode): void
    {
        // Local (UF, esfera, município)
        $q->where(function (QueryBuilder $w) use ($c): void {
            $w->whereIn('concursos.uf', $c->ufs ?: ['__none__'])
                ->orWhere(fn(QueryBuilder $n) => $n->whereNull('concursos.uf')->where('concursos.esfera', Esfera::Federal->value));
        });
        $q->whereIn('concursos.esfera', array_map(static fn(Esfera $e) => $e->value, $c->esferas) ?: ['__none__']);
        if ($c->municipios !== []) {
            $q->where(fn(QueryBuilder $w) => $w
                ->where('concursos.esfera', '!=', Esfera::Municipal->value)
                ->orWhereIn('concursos.municipio_id', $c->municipios));
        }

        // Escolaridade (desconhecida passa; técnico conta como médio)
        $aceitos = $this->escolaridadesAceitas($c->escolaridades);
        $q->where(fn(QueryBuilder $w) => $w->whereNull('cargos.escolaridade')->orWhereIn('cargos.escolaridade', $aceitos ?: ['__none__']));

        if ($c->apenasPrioritarios) {
            $q->where(fn(QueryBuilder $w) => $w->where('cargos.is_ti', true)->orWhere('cargos.is_tec_enfermagem', true));
        }

        if ($c->palavrasChave !== []) {
            $q->where(function (QueryBuilder $w) use ($c): void {
                foreach ($c->palavrasChave as $k) {
                    $k = TextNormalizer::normalize($k);
                    if ($k !== '') {
                        $w->orWhereRaw("f_unaccent(lower(cargos.nome || ' ' || concursos.titulo)) like ?", ['%' . $k . '%']);
                    }
                }
            });
        }

        // Formação exigida: aceita, exceção (lista livre de cargos) ou desconhecida (= a confirmar)
        [$exc, $excBindings] = $this->excecoesSql($c);
        $aceitas = '{' . implode(',', array_map(static fn(Formacao $f) => $f->value, $c->formacoes)) . '}';
        $formacaoFalha = "(cargos.formacao is not null and not (cargos.formacao = any(?::text[])) and not {$exc})";
        $formacaoFalhaBindings = [$aceitas, ...$excBindings];
        $formacaoConhecida = "(cargos.formacao is not null or {$exc})";

        // Salário (Técnico em Enfermagem é isento do mínimo; espelha CargoFilter::aplicaSalarioMinimo())
        $min = $c->salarioMinimoCentavos;
        if ($min > 0) {
            $value = $this->effectiveSalarySql($c);
            $salarioFalha = "(not cargos.is_tec_enfermagem and ((({$value}) is not null and ({$value}) < ?)"
                . " or (({$value}) is null and cargos.salario_estimado and cargos.salario_max is not null and cargos.salario_max < ?)))";
            $salarioFalhaBindings = [$min, $min];
            $salarioConhecido = "(cargos.is_tec_enfermagem or ({$value}) is not null)";
        } else {
            $salarioFalha = 'false';
            $salarioFalhaBindings = [];
            $salarioConhecido = 'true';
        }

        $q->whereRaw("not {$formacaoFalha}", $formacaoFalhaBindings)
            ->whereRaw("not {$salarioFalha}", $salarioFalhaBindings);

        if ($mode === self::MODE_MATCH) {
            $q->whereRaw($formacaoConhecida, $excBindings)->whereRaw($salarioConhecido);

            return;
        }

        // MODE_UNKNOWN ("a confirmar"): nada reprova, mas falta saber a formação e/ou o salário.
        if (! $c->incluirAConfirmar) {
            $q->whereRaw('false');

            return;
        }
        $q->whereRaw("not ({$formacaoConhecida} and {$salarioConhecido})", $excBindings);
    }

    /** @return array{0: string, 1: list<string>} condição SQL "nome do cargo contém alguma exceção" */
    private function excecoesSql(FilterCriteria $c): array
    {
        $terms = array_values(array_filter(array_map(TextNormalizer::normalize(...), $c->formacoesExcecoes)));
        if ($terms === []) {
            return ['false', []];
        }

        return [
            '(' . implode(' or ', array_fill(0, count($terms), 'cargos.nome_normalizado like ?')) . ')',
            array_map(static fn(string $t) => '%' . $t . '%', $terms),
        ];
    }

    /** Expressão SQL do valor comparado com o mínimo (null = desconhecido). Espelha CargoFilter::effectiveSalary(). */
    public function effectiveSalarySql(FilterCriteria $c): string
    {
        $fields = $c->salarioCampo === SalarioCampo::SalarioBase
            ? 'cargos.salario_base, cargos.remuneracao_total'
            : 'cargos.remuneracao_total, cargos.salario_base';
        $faixa = $c->faixaModo === FaixaSalarialModo::Maximo
            ? 'cargos.salario_max, cargos.salario_min'
            : 'cargos.salario_min, cargos.salario_max';

        return "case when cargos.salario_estimado then null else coalesce({$fields}, {$faixa}) end";
    }

    /** @param  array<string, mixed>  $f */
    private function applyCargoFilters(QueryBuilder $q, array $f): void
    {
        if (isset($f['escolaridade'])) {
            $levels = array_map(static fn(string $v) => Escolaridade::from($v), (array) $f['escolaridade']);
            $q->whereIn('cargos.escolaridade', $this->escolaridadesAceitas($levels));
        }
        if (isset($f['salario_min'])) {
            // Em reais na URL; compara com o maior valor conhecido do cargo (inclui teto estimado).
            $q->whereRaw('coalesce(cargos.remuneracao_total, cargos.salario_base, cargos.salario_max, cargos.salario_min) >= ?', [(int) $f['salario_min'] * 100]);
        }
        if (! empty($f['prioritarios'])) {
            $q->where(fn(QueryBuilder $w) => $w->where('cargos.is_ti', true)->orWhere('cargos.is_tec_enfermagem', true));
        }
    }

    /**
     * @param  Builder<Concurso>  $query
     * @param  array<string, mixed>  $f
     */
    private function applyConcursoFilters(Builder $query, array $f, ?int $userId): void
    {
        if (! empty($f['uf'])) {
            $query->whereIn('concursos.uf', (array) $f['uf']);
        }
        if (! empty($f['municipio'])) {
            $query->where('concursos.municipio_id', (int) $f['municipio']);
        }
        if (! empty($f['esfera'])) {
            $query->whereIn('concursos.esfera', (array) $f['esfera']);
        }
        if (! empty($f['banca'])) {
            $query->where('concursos.banca_id', (int) $f['banca']);
        }
        if (! empty($f['tipo'])) {
            $query->where('concursos.tipo', (string) $f['tipo']);
        }

        $status = (array) ($f['status'] ?? []);
        if ($status === [] || in_array('ativos', $status, true)) {
            // Padrão: só o que ainda está em andamento (exclui encerrados, homologados, cancelados).
            $query->whereIn('concursos.status', array_map(static fn(ConcursoStatus $s) => $s->value, [
                ConcursoStatus::Previsto, ConcursoStatus::Autorizado, ConcursoStatus::BancaDefinida,
                ConcursoStatus::EditalPublicado, ConcursoStatus::InscricoesAbertas, ConcursoStatus::Suspenso,
            ]));
        } elseif (! in_array('todos', $status, true)) {
            $query->whereIn('concursos.status', $status);
        }

        if (! empty($f['prazo'])) {
            $dias = (int) $f['prazo'];
            $query->whereNotNull('concursos.inscricao_fim')
                ->whereBetween('concursos.inscricao_fim', [today()->toDateString(), today()->addDays($dias)->toDateString()]);
        }

        if (! empty($f['descobertos_desde'])) {
            $query->where('concursos.first_seen_at', '>=', $f['descobertos_desde']);
        }

        if (isset($f['q']) && trim((string) $f['q']) !== '') {
            $query->search((string) $f['q']);
        }

        if (! empty($f['favoritos']) && $userId !== null) {
            $query->whereExists(fn(QueryBuilder $q) => $q->selectRaw('1')->from('user_concurso')
                ->whereColumn('user_concurso.concurso_id', 'concursos.id')
                ->where('user_concurso.user_id', $userId)
                ->where('user_concurso.favorito', true));
        }

        if ($userId !== null && empty($f['mostrar_descartados'])) {
            $query->whereNotExists(fn(QueryBuilder $q) => $q->selectRaw('1')->from('user_concurso')
                ->whereColumn('user_concurso.concurso_id', 'concursos.id')
                ->where('user_concurso.user_id', $userId)
                ->where('user_concurso.status_pessoal', 'descartado'));
        }
    }

    /** @param  Builder<Concurso>  $query */
    private function applySort(Builder $query, string $ordem): void
    {
        match ($ordem) {
            'salario' => $query->orderByRaw('concursos.salario_max_centavos desc nulls last'),
            'prazo' => $query->orderByRaw('concursos.inscricao_fim asc nulls last'),
            'recentes' => $query->orderByDesc('concursos.first_seen_at'),
            // Padrão: áreas prioritárias (TI e Técnico em Enfermagem) primeiro, depois os mais recentes.
            default => $query->orderByRaw('(concursos.has_ti or concursos.has_tec_enfermagem) desc')->orderByDesc('concursos.first_seen_at'),
        };
        $query->orderByDesc('concursos.id');
    }

    /**
     * @param  list<Escolaridade>  $levels
     * @return list<string>
     */
    private function escolaridadesAceitas(array $levels): array
    {
        $out = [];
        foreach ($levels as $e) {
            $out[] = $e->value;
            if ($e->nivelFiltro() === Escolaridade::Medio) {
                $out[] = Escolaridade::Medio->value;
                $out[] = Escolaridade::Tecnico->value;
            }
        }

        return array_values(array_unique($out));
    }
}
