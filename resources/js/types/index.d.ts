import type { route as ziggyRoute } from 'ziggy-js';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'user';
    is_admin: boolean;
    two_factor_enabled: boolean;
}

export interface SharedProps {
    appName: string;
    auth: { user: AuthUser | null };
    unreadNotifications: number;
    flash: { success: string | null; error: string | null; status: string | null };
    vapidPublicKey: string | null;
    errors: Record<string, string>;
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}

declare global {
    const route: typeof ziggyRoute;
}

declare module 'vue' {
    interface ComponentCustomProperties {
        route: typeof ziggyRoute;
    }
}

export {};
