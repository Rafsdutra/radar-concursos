import type { Paginated } from './concursos';

export interface NotificationItem {
    id: string;
    type: string;
    type_label: string | null;
    title: string;
    body: string;
    path: string | null;
    prioritario: boolean;
    read: boolean;
    created_at: string | null;
}

export interface ChannelPreference {
    enabled: boolean;
    frequency: string;
}

export interface PreferenceRow {
    type: string;
    label: string;
    channels: Record<string, ChannelPreference>;
}

export interface NotificationSettings {
    preferences: PreferenceRow[];
    quiet_hours_start: string | null;
    quiet_hours_end: string | null;
    digest_time: string;
    reminder_days: number[];
    push_devices: number;
}

export interface Option {
    value: string;
    label: string;
}

export type NotificationPage = Paginated<NotificationItem>;
