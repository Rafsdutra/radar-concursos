export interface DuplicateSide {
    id: number;
    titulo: string;
    tipo: string;
    tipo_label: string;
    status_label: string;
    numero_edital: string | null;
    local: string | null;
    inscricao_inicio: string | null;
    inscricao_fim: string | null;
    data_prova: string | null;
    vagas_total: number | null;
    fontes: number;
    cargos_total: number;
    cargos: string[];
    first_seen_at: string;
}

export interface DuplicatePair {
    key: string;
    orgao: string | null;
    sinais: { code: string; label: string }[];
    cargos_em_comum: number;
    mesmo_tipo: boolean;
    a: DuplicateSide;
    b: DuplicateSide;
}

export interface TipoOption {
    value: string;
    label: string;
}
