export type FiltroCargo = 'match' | 'a_confirmar' | 'no_match';
export type StatusPessoal = 'interessado' | 'inscrito' | 'descartado';

export interface Tracking {
    favorito: boolean;
    status_pessoal: StatusPessoal | null;
    anotacoes: string | null;
}

export interface ConcursoSummary {
    id: number;
    titulo: string;
    orgao: string;
    uf: string | null;
    municipio: string | null;
    esfera: string;
    esfera_label: string;
    tipo: 'concurso_publico' | 'processo_seletivo';
    status: string;
    status_label: string;
    banca: { id: number; nome: string; sigla: string | null } | null;
    inscricao_fim: string | null;
    dias_restantes: number | null;
    vagas_total: number | null;
    salario_max: number | null;
    salario_faixa_min: number | null;
    salario_faixa_max: number | null;
    has_ti: boolean;
    has_tec_enfermagem: boolean;
    first_seen_at: string;
    tracking: Tracking | null;
}

export interface ConcursoCard extends ConcursoSummary {
    cargos_total: number;
    cargos_destaque: { nome: string; is_ti: boolean; is_tec_enfermagem: boolean; filtro: FiltroCargo }[];
    cargos_destaque_total: number;
}

export interface CargoDetail {
    id: number;
    nome: string;
    is_ti: boolean;
    is_tec_enfermagem: boolean;
    escolaridade: string | null;
    escolaridade_label: string | null;
    formacao: string | null;
    formacao_label: string;
    vagas: number | null;
    cadastro_reserva: boolean;
    salario_base: number | null;
    remuneracao_total: number | null;
    salario_min: number | null;
    salario_max: number | null;
    salario_estimado: boolean;
    jornada: string | null;
    filtro: FiltroCargo;
}

export interface ConcursoDetail extends ConcursoSummary {
    resumo: string | null;
    numero_edital: string | null;
    inscricao_inicio: string | null;
    data_prova: string | null;
    taxa_min: number | null;
    taxa_max: number | null;
    url_edital: string | null;
    url_inscricao: string | null;
    url_pagina: string | null;
    poder: string;
    confianca: number;
    needs_review: boolean;
    review_reasons: string[];
    last_checked_at: string | null;
    cargos: CargoDetail[];
    documents: { id: number; tipo: string; tipo_label: string; titulo: string | null; url: string }[];
    events: {
        id: number;
        type: string;
        label: string;
        payload: Record<string, unknown>;
        occurred_at: string;
        fonte: string | null;
    }[];
    sources: { nome: string; url: string; title: string | null; first_seen_at: string; last_seen_at: string }[];
}

export interface Option<T = string> {
    value: T;
    label: string;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface CriteriaForm {
    ufs: string[];
    escolaridades: string[];
    esferas: string[];
    salario_minimo: number;
    salario_campo: string;
    faixa_modo: string;
    incluir_a_confirmar: boolean;
    formacoes: string[];
    formacoes_excecoes: string[];
    apenas_prioritarios: boolean;
    municipios: number[];
    palavras_chave: string[];
}

export interface CriteriaOptions {
    ufs: { sigla: string; nome: string; monitorada: boolean }[];
    escolaridades: Option[];
    esferas: Option[];
    salario_campos: Option[];
    faixa_modos: Option[];
    formacoes: Option[];
}

export interface MunicipioOption {
    ibge_id: number;
    nome: string;
    uf: string;
}
