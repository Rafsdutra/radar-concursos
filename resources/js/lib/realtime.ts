import { echo, echoIsConfigured } from '@laravel/echo-vue';

export interface AlertBroadcast {
    id: string;
    type: string;
    title: string;
    body: string;
    path: string | null;
    prioritario: boolean;
}

type Handler = (alert: AlertBroadcast) => void;

let subscribedUser: number | null = null;
let handler: Handler | null = null;

/**
 * Escuta os alertas do usuário no canal privado (Reverb). Inscreve uma única vez por sessão;
 * o layout só troca o callback a cada página.
 */
export function onAlert(userId: number, callback: Handler): void {
    handler = callback;
    if (!echoIsConfigured() || subscribedUser === userId) return;

    subscribedUser = userId;
    echo()
        .private(`App.Models.User.${userId}`)
        .notification((payload: AlertBroadcast) => handler?.(payload));
}
