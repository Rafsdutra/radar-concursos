<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import MultiSelect from 'primevue/multiselect';
import Paginator, { type PageState } from 'primevue/paginator';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Tab from 'primevue/tab';
import TabList from 'primevue/tablist';
import TabPanel from 'primevue/tabpanel';
import TabPanels from 'primevue/tabpanels';
import Tabs from 'primevue/tabs';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, ref } from 'vue';

import FieldError from '@/Components/FieldError.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRelative } from '@/lib/format';
import { pushState, subscribePush, unsubscribePush, type PushState } from '@/lib/push';
import type { NotificationPage, NotificationSettings, Option } from '@/types/notifications';

const props = defineProps<{
    notifications: NotificationPage;
    filtro: 'todas' | 'nao_lidas';
    settings: NotificationSettings;
    channels: Option[];
    frequencies: Option[];
}>();

const page = usePage();
const toast = useToast();
const tab = ref('lista');

// --- Lista ---------------------------------------------------------------
const filtroOptions = [
    { label: 'Todas', value: 'todas' },
    { label: 'Não lidas', value: 'nao_lidas' },
];

function changeFiltro(value: string): void {
    router.get(route('notifications.index'), value === 'nao_lidas' ? { filtro: value } : {}, {
        preserveState: true,
        preserveScroll: true,
    });
}

function onPage(e: PageState): void {
    router.get(
        route('notifications.index'),
        { ...(props.filtro === 'nao_lidas' ? { filtro: 'nao_lidas' } : {}), page: e.page + 1 },
        { preserveState: true },
    );
}

function markAllRead(): void {
    router.post(route('notifications.read-all'), {}, { preserveScroll: true });
}

// --- Preferências ----------------------------------------------------------
const form = useForm({
    preferences: props.settings.preferences.flatMap((row) =>
        props.channels.map((c) => ({
            type: row.type,
            channel: c.value,
            enabled: row.channels[c.value]?.enabled ?? false,
            frequency: row.channels[c.value]?.frequency ?? 'imediato',
        })),
    ),
    quiet_hours_start: props.settings.quiet_hours_start ?? '',
    quiet_hours_end: props.settings.quiet_hours_end ?? '',
    digest_time: props.settings.digest_time,
    reminder_days: [...props.settings.reminder_days],
});

function pref(type: string, channel: string) {
    return form.preferences.find((p) => p.type === type && p.channel === channel)!;
}

const reminderOptions = [0, 1, 2, 3, 5, 7, 10, 15].map((d) => ({
    value: d,
    label: d === 0 ? 'No dia' : d === 1 ? '1 dia antes' : `${d} dias antes`,
}));

function saveSettings(): void {
    form.transform((data) => ({
        ...data,
        quiet_hours_start: data.quiet_hours_start || null,
        quiet_hours_end: data.quiet_hours_end || null,
    })).put(route('notifications.settings'), { preserveScroll: true });
}

// --- Push ----------------------------------------------------------------
const push = ref<PushState | 'loading'>('loading');
const pushBusy = ref(false);
const vapidKey = computed(() => page.props.vapidPublicKey);

onMounted(async () => {
    push.value = await pushState().catch(() => 'unsupported' as const);
});

async function togglePush(): Promise<void> {
    if (!vapidKey.value) return;
    pushBusy.value = true;
    try {
        push.value = push.value === 'subscribed' ? await unsubscribePush() : await subscribePush(vapidKey.value);
        if (push.value === 'denied') {
            toast.add({ severity: 'warn', summary: 'Permissão de notificação negada no navegador.', life: 6000 });
        }
        router.reload({ only: ['settings'] });
    } catch {
        toast.add({ severity: 'error', summary: 'Não foi possível configurar o push neste dispositivo.', life: 6000 });
    } finally {
        pushBusy.value = false;
    }
}

function sendTest(): void {
    router.post(route('push.test'), {}, { preserveScroll: true });
}

const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
const standalone = window.matchMedia?.('(display-mode: standalone)').matches ?? false;
</script>

<template>
    <AppLayout title="Notificações">
        <Tabs v-model:value="tab" class="mx-auto max-w-3xl">
            <TabList>
                <Tab value="lista">Notificações</Tab>
                <Tab value="preferencias">Preferências</Tab>
            </TabList>
            <TabPanels class="!px-0">
                <!-- Lista -->
                <TabPanel value="lista">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <SelectButton
                            :model-value="filtro"
                            :options="filtroOptions"
                            option-label="label"
                            option-value="value"
                            :allow-empty="false"
                            size="small"
                            @update:model-value="changeFiltro"
                        />
                        <Button
                            v-if="page.props.unreadNotifications > 0"
                            label="Marcar todas como lidas"
                            icon="pi pi-check"
                            text
                            size="small"
                            @click="markAllRead"
                        />
                    </div>

                    <p v-if="!notifications.data.length" class="py-12 text-center text-sm text-surface-500">
                        {{ filtro === 'nao_lidas' ? 'Nenhuma notificação não lida.' : 'Nenhuma notificação ainda.' }}
                    </p>

                    <ul v-else class="flex flex-col gap-2">
                        <li v-for="n in notifications.data" :key="n.id">
                            <Link
                                :href="route('notifications.open', n.id)"
                                class="flex gap-3 rounded-xl border p-3 transition-colors hover:bg-surface-50 dark:hover:bg-surface-800"
                                :class="
                                    n.read
                                        ? 'border-surface-200 dark:border-surface-800'
                                        : 'border-primary/40 bg-primary/5 dark:border-primary/40'
                                "
                            >
                                <span
                                    class="mt-1.5 size-2 shrink-0 rounded-full"
                                    :class="n.read ? 'bg-transparent' : 'bg-primary'"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center gap-2 text-xs text-surface-500">
                                        <span>{{ n.type_label }}</span>
                                        <i v-if="n.prioritario" class="pi pi-star-fill text-amber-500" />
                                        <span class="ml-auto shrink-0">{{ formatRelative(n.created_at) }}</span>
                                    </span>
                                    <span class="block font-medium" :class="{ 'font-semibold': !n.read }">
                                        {{ n.title }}
                                    </span>
                                    <span class="block text-sm text-surface-600 dark:text-surface-300">{{
                                        n.body
                                    }}</span>
                                </span>
                            </Link>
                        </li>
                    </ul>

                    <Paginator
                        v-if="notifications.last_page > 1"
                        class="mt-4"
                        :first="(notifications.current_page - 1) * notifications.per_page"
                        :rows="notifications.per_page"
                        :total-records="notifications.total"
                        template="PrevPageLink CurrentPageReport NextPageLink"
                        current-page-report-template="{first}–{last} de {totalRecords}"
                        @page="onPage"
                    />
                </TabPanel>

                <!-- Preferências -->
                <TabPanel value="preferencias">
                    <section
                        class="mb-4 rounded-xl border border-surface-200 p-4 dark:border-surface-800"
                        aria-labelledby="push-title"
                    >
                        <h2 id="push-title" class="font-medium">Push neste dispositivo</h2>
                        <p class="mt-1 text-sm text-surface-500">
                            {{ settings.push_devices }} dispositivo(s) com push ativado na sua conta.
                        </p>
                        <Message v-if="!vapidKey" severity="warn" class="mt-3" size="small">
                            Push não configurado no servidor (chaves VAPID ausentes).
                        </Message>
                        <Message v-else-if="push === 'unsupported'" severity="secondary" class="mt-3" size="small">
                            <template v-if="isIos && !standalone">
                                No iPhone, adicione o Radar à tela de início (Compartilhar → Adicionar à Tela de Início)
                                e abra por lá para ativar o push.
                            </template>
                            <template v-else>Este navegador não suporta notificações push.</template>
                        </Message>
                        <Message v-else-if="push === 'denied'" severity="warn" class="mt-3" size="small">
                            As notificações estão bloqueadas nas configurações do navegador para este site.
                        </Message>
                        <div
                            v-if="vapidKey && (push === 'subscribed' || push === 'unsubscribed')"
                            class="mt-3 flex flex-wrap gap-2"
                        >
                            <Button
                                :label="push === 'subscribed' ? 'Desativar push' : 'Ativar push'"
                                :icon="push === 'subscribed' ? 'pi pi-bell-slash' : 'pi pi-bell'"
                                :severity="push === 'subscribed' ? 'secondary' : undefined"
                                :loading="pushBusy"
                                size="small"
                                @click="togglePush"
                            />
                            <Button
                                v-if="push === 'subscribed'"
                                label="Enviar teste"
                                icon="pi pi-send"
                                outlined
                                size="small"
                                @click="sendTest"
                            />
                        </div>
                    </section>

                    <form class="flex flex-col gap-4" @submit.prevent="saveSettings">
                        <section class="rounded-xl border border-surface-200 p-4 dark:border-surface-800">
                            <h2 class="mb-3 font-medium">O que avisar e por onde</h2>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-xs text-surface-500">
                                            <th class="py-2 pr-2 font-medium">Tipo</th>
                                            <th
                                                v-for="c in channels"
                                                :key="c.value"
                                                class="px-2 py-2 text-center font-medium"
                                            >
                                                {{ c.label }}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="row in settings.preferences"
                                            :key="row.type"
                                            class="border-t border-surface-100 dark:border-surface-800"
                                        >
                                            <td class="py-2 pr-2">{{ row.label }}</td>
                                            <td v-for="c in channels" :key="c.value" class="px-2 py-2 text-center">
                                                <div class="flex flex-col items-center gap-1">
                                                    <Checkbox
                                                        v-model="pref(row.type, c.value).enabled"
                                                        binary
                                                        :aria-label="`${row.label} por ${c.label}`"
                                                    />
                                                    <Select
                                                        v-if="c.value === 'mail' && pref(row.type, c.value).enabled"
                                                        v-model="pref(row.type, c.value).frequency"
                                                        :options="frequencies"
                                                        option-label="label"
                                                        option-value="value"
                                                        size="small"
                                                        class="w-36"
                                                        :aria-label="`Frequência do e-mail: ${row.label}`"
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section
                            class="grid gap-4 rounded-xl border border-surface-200 p-4 sm:grid-cols-2 dark:border-surface-800"
                        >
                            <div>
                                <label class="mb-1 block text-sm font-medium" for="quiet-start">Silêncio do push</label>
                                <div class="flex items-center gap-2">
                                    <InputText
                                        id="quiet-start"
                                        v-model="form.quiet_hours_start"
                                        type="time"
                                        class="w-28"
                                    />
                                    <span class="text-sm text-surface-500">até</span>
                                    <InputText
                                        v-model="form.quiet_hours_end"
                                        type="time"
                                        class="w-28"
                                        aria-label="Fim do silêncio"
                                    />
                                </div>
                                <small class="text-xs text-surface-500">
                                    Pushes nesse horário saem quando o silêncio acaba. Vazio = sem silêncio.
                                </small>
                                <FieldError :message="form.errors.quiet_hours_start ?? form.errors.quiet_hours_end" />
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium" for="digest"
                                    >Horário do resumo por e-mail</label
                                >
                                <InputText id="digest" v-model="form.digest_time" type="time" class="w-28" />
                                <FieldError :message="form.errors.digest_time" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-sm font-medium" for="reminders">
                                    Lembretes de prazo de inscrição e de prova
                                </label>
                                <MultiSelect
                                    v-model="form.reminder_days"
                                    input-id="reminders"
                                    :options="reminderOptions"
                                    option-label="label"
                                    option-value="value"
                                    display="chip"
                                    :selection-limit="5"
                                    placeholder="Sem lembretes"
                                    fluid
                                />
                                <small class="text-xs text-surface-500">
                                    Prazo: concursos favoritados ou marcados como "interessado". Prova: marcados como
                                    "inscrito".
                                </small>
                                <FieldError :message="form.errors.reminder_days" />
                            </div>
                        </section>

                        <div class="flex justify-end">
                            <Button
                                type="submit"
                                label="Salvar preferências"
                                icon="pi pi-save"
                                :loading="form.processing"
                            />
                        </div>
                    </form>
                </TabPanel>
            </TabPanels>
        </Tabs>
    </AppLayout>
</template>
