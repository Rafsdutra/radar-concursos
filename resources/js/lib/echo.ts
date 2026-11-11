import { configureEcho } from '@laravel/echo-vue';

/**
 * Configura o Laravel Echo para o Reverb. Só ativa quando a chave está definida,
 * para que o app funcione mesmo sem o servidor de WebSockets rodando.
 */
export function setupEcho(): void {
    const key = import.meta.env.VITE_REVERB_APP_KEY as string | undefined;
    if (!key) return;

    const scheme = (import.meta.env.VITE_REVERB_SCHEME as string | undefined) ?? 'https';

    configureEcho({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST as string,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}
