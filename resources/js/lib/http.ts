function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match?.[1] ? decodeURIComponent(match[1]) : '';
}

/** Envia JSON para endpoints auxiliares (fora do fluxo Inertia), com CSRF. */
export async function sendJson<T>(
    method: 'POST' | 'DELETE',
    url: string,
    body: unknown,
    signal?: AbortSignal,
): Promise<T> {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
        signal,
    });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return (await res.json()) as T;
}

export function postJson<T>(url: string, body: unknown, signal?: AbortSignal): Promise<T> {
    return sendJson<T>('POST', url, body, signal);
}
