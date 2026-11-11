<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\Contracts\ConcursoSearch;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros da listagem (vêm da URL). Valores inválidos são rejeitados com 422,
 * nunca repassados para a consulta.
 */
class ConcursoIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', Rule::in([ConcursoSearch::TAB_PADRAO, ConcursoSearch::TAB_DESCONHECIDO, ConcursoSearch::TAB_TODOS])],
            'q' => ['nullable', 'string', 'max:120'],
            'uf' => ['nullable', 'array', 'max:27'],
            'uf.*' => ['string', 'size:2', 'alpha'],
            'municipio' => ['nullable', 'integer', 'exists:municipios,ibge_id'],
            'esfera' => ['nullable', 'array'],
            'esfera.*' => [Rule::in(Esfera::values())],
            'escolaridade' => ['nullable', 'array'],
            'escolaridade.*' => [Rule::in(Escolaridade::values())],
            'salario_min' => ['nullable', 'integer', 'min:0', 'max:200000'],
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::in([...ConcursoStatus::values(), 'ativos', 'todos'])],
            'prioritarios' => ['nullable', 'boolean'],
            'banca' => ['nullable', 'integer', 'exists:bancas,id'],
            'tipo' => ['nullable', Rule::in(['concurso_publico', 'processo_seletivo'])],
            'prazo' => ['nullable', 'integer', Rule::in([3, 7, 15, 30])],
            'ordem' => ['nullable', Rule::in(['relevancia', 'salario', 'prazo', 'recentes'])],
            'perfil' => ['nullable', 'integer'],
            'favoritos' => ['nullable', 'boolean'],
            'mostrar_descartados' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        $data = $this->validated();
        if (isset($data['uf'])) {
            $data['uf'] = array_map('mb_strtoupper', (array) $data['uf']);
        }
        foreach (['prioritarios', 'favoritos', 'mostrar_descartados'] as $bool) {
            if (isset($data[$bool])) {
                $data[$bool] = filter_var($data[$bool], FILTER_VALIDATE_BOOLEAN);
            }
        }
        unset($data['page']);

        return array_filter($data, static fn($v) => $v !== null && $v !== [] && $v !== '' && $v !== false);
    }

    /** Município filtrado (para exibir o rótulo no autocomplete). */
    public function municipioId(): ?int
    {
        $id = $this->validated('municipio');

        return $id === null ? null : (int) $id;
    }
}
