const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 2 });
const brlShort = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 });
const dateFmt = new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: 'UTC',
});

/** Centavos → "R$ 4.512,33". */
export function money(cents: number | null | undefined, short = false): string {
    if (cents == null) return '—';
    return (short ? brlShort : brl).format(cents / 100);
}

/** Faixa/valor de um cargo, deixando claro quando é só o teto estimado do concurso. */
export function cargoSalary(c: {
    remuneracao_total: number | null;
    salario_base: number | null;
    salario_min: number | null;
    salario_max: number | null;
    salario_estimado: boolean;
}): string {
    if (c.salario_estimado)
        return c.salario_max != null ? `até ${money(c.salario_max, true)} (faixa do concurso)` : 'não informado';
    if (c.remuneracao_total != null && c.salario_base != null && c.remuneracao_total !== c.salario_base) {
        return `${money(c.remuneracao_total)} (base ${money(c.salario_base)})`;
    }
    if (c.remuneracao_total != null || c.salario_base != null) return money(c.remuneracao_total ?? c.salario_base);
    if (c.salario_min != null && c.salario_max != null)
        return `${money(c.salario_min, true)} a ${money(c.salario_max, true)}`;
    if (c.salario_max != null) return `até ${money(c.salario_max)}`;
    return 'não informado';
}

/** "2026-11-24" → "24/11/2026" (datas sem horário, sem deslocar fuso). */
export function date(iso: string | null | undefined): string {
    return iso ? dateFmt.format(new Date(`${iso.slice(0, 10)}T00:00:00Z`)) : '—';
}

export function prazoLabel(dias: number | null): string | null {
    if (dias == null) return null;
    if (dias < 0) return 'encerrado';
    if (dias === 0) return 'termina hoje';
    if (dias === 1) return 'termina amanhã';
    return `${dias} dias`;
}

export function prazoSeverity(dias: number | null): 'danger' | 'warn' | 'info' | 'secondary' {
    if (dias == null || dias < 0) return 'secondary';
    if (dias <= 3) return 'danger';
    if (dias <= 7) return 'warn';
    return 'info';
}
