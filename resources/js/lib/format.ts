const dateTimeFmt = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
const relativeFmt = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });

export function formatDateTime(iso: string | null | undefined): string {
    return iso ? dateTimeFmt.format(new Date(iso)) : '—';
}

/** "há 3 horas", "há 2 dias". */
export function formatRelative(iso: string | null | undefined): string {
    if (!iso) return 'nunca';
    const diffSec = (new Date(iso).getTime() - Date.now()) / 1000;
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];
    for (const [unit, secs] of units) {
        if (Math.abs(diffSec) >= secs) return relativeFmt.format(Math.round(diffSec / secs), unit);
    }
    return 'agora';
}

export function formatFrequency(minutes: number): string {
    if (minutes === 0) return 'sob demanda';
    if (minutes >= 1440 && minutes % 1440 === 0)
        return minutes === 1440 ? '1x por dia' : `a cada ${minutes / 1440} dias`;
    return minutes % 60 === 0 ? `a cada ${minutes / 60} h` : `a cada ${minutes} min`;
}

export function formatDuration(ms: number | null | undefined): string {
    if (ms == null) return '—';
    const s = Math.round(ms / 1000);
    return s >= 60 ? `${Math.floor(s / 60)} min ${s % 60} s` : `${s} s`;
}
