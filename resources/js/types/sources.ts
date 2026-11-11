export interface SourceRow {
    id: number;
    slug: string;
    nome: string;
    tipo: string;
    tipo_label: string;
    base_url: string | null;
    ativa: boolean;
    frequencia_minutos: number;
    disabled_reason: string | null;
    last_run_at: string | null;
    last_success_at: string | null;
    last_error: string | null;
    consecutive_failures: number;
    concursos_count: number;
    implemented: boolean;
    healthy: boolean;
}

export interface SourceRunRow {
    id: number;
    trigger: string;
    status: 'running' | 'success' | 'partial' | 'failed' | 'skipped';
    status_label: string;
    started_at: string;
    duration_ms: number | null;
    items_read: number;
    items_new: number;
    items_updated: number;
    items_skipped: number;
    errors_count: number;
    errors: { message: string; url: string | null; at: string }[];
}
