import { sendJson } from './http';

/**
 * Web Push (VAPID): registro do service worker, assinatura e cancelamento no dispositivo.
 * No iOS só funciona com a PWA adicionada à tela inicial (16.4+).
 */

export type PushState = 'unsupported' | 'denied' | 'subscribed' | 'unsubscribed';

export function pushSupported(): boolean {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

export function registerServiceWorker(): void {
    if (!('serviceWorker' in navigator)) return;
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {
            /* sem SW o app funciona normalmente, só sem push */
        });
    });
}

async function registration(): Promise<ServiceWorkerRegistration> {
    const existing = await navigator.serviceWorker.getRegistration('/');
    return existing ?? navigator.serviceWorker.register('/sw.js');
}

export async function pushState(): Promise<PushState> {
    if (!pushSupported()) return 'unsupported';
    if (Notification.permission === 'denied') return 'denied';
    const reg = await registration();
    const sub = await reg.pushManager.getSubscription();
    return sub ? 'subscribed' : 'unsubscribed';
}

function urlBase64ToUint8Array(base64: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    const out = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
}

export async function subscribePush(vapidPublicKey: string): Promise<PushState> {
    if (!pushSupported()) return 'unsupported';
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return permission === 'denied' ? 'denied' : 'unsubscribed';

    const reg = await registration();
    const sub =
        (await reg.pushManager.getSubscription()) ??
        (await reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
        }));

    const encoding = (PushManager as unknown as { supportedContentEncodings?: string[] }).supportedContentEncodings ?? [
        'aes128gcm',
    ];
    await sendJson('POST', route('push.subscribe'), {
        ...sub.toJSON(),
        content_encoding: encoding.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
    });

    return 'subscribed';
}

export async function unsubscribePush(): Promise<PushState> {
    if (!pushSupported()) return 'unsupported';
    const reg = await registration();
    const sub = await reg.pushManager.getSubscription();
    if (sub) {
        await sendJson('DELETE', route('push.unsubscribe'), { endpoint: sub.endpoint });
        await sub.unsubscribe();
    }
    return 'unsubscribed';
}
