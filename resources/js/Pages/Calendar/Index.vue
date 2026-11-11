<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import { computed } from 'vue';

import AppLayout from '@/Layouts/AppLayout.vue';

interface CalendarItem {
    date: string;
    kind: 'inscricao_inicio' | 'inscricao_fim' | 'prova';
    label: string;
    concurso: {
        id: number;
        orgao: string;
        titulo: string;
        uf: string | null;
        municipio: string | null;
        prioritario: boolean;
    };
}

const props = defineProps<{
    month: string;
    today: string;
    escopo: 'compativeis' | 'favoritos' | 'inscritos';
    events: CalendarItem[];
    profile: { id: number; nome: string } | null;
    profiles: { id: number; nome: string }[];
}>();

const escopos = [
    { label: 'Compatíveis', value: 'compativeis' },
    { label: 'Favoritos', value: 'favoritos' },
    { label: 'Inscrito', value: 'inscritos' },
];

const WEEKDAYS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
const KIND_CLASS: Record<CalendarItem['kind'], string> = {
    inscricao_inicio: 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
    inscricao_fim: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
    prova: 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200',
};
const KIND_SHORT: Record<CalendarItem['kind'], string> = {
    inscricao_inicio: 'Abre',
    inscricao_fim: 'Encerra',
    prova: 'Prova',
};

const [year, monthNum] = props.month.split('-').map(Number) as [number, number];

const title = computed(() =>
    new Date(year, monthNum - 1, 1).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' }),
);

const byDate = computed(() => {
    const map: Record<string, CalendarItem[]> = {};
    for (const e of props.events) (map[e.date] ??= []).push(e);
    return map;
});

/** Semanas do mês (com dias do mês anterior/seguinte como null). */
const weeks = computed(() => {
    const first = new Date(year, monthNum - 1, 1);
    const days = new Date(year, monthNum, 0).getDate();
    const cells: (string | null)[] = Array(first.getDay()).fill(null);
    for (let d = 1; d <= days; d++) {
        cells.push(`${props.month}-${String(d).padStart(2, '0')}`);
    }
    while (cells.length % 7) cells.push(null);
    const out: (string | null)[][] = [];
    for (let i = 0; i < cells.length; i += 7) out.push(cells.slice(i, i + 7));
    return out;
});

const daysWithEvents = computed(() => Object.keys(byDate.value).sort());

function shift(delta: number): void {
    const d = new Date(year, monthNum - 1 + delta, 1);
    visit({ mes: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}` });
}

function visit(overrides: Record<string, string | number | undefined>): void {
    router.get(
        route('calendar.index'),
        { mes: props.month, escopo: props.escopo, perfil: props.profile?.id, ...overrides },
        { preserveScroll: true, preserveState: true },
    );
}

function dayNumber(date: string): number {
    return Number(date.slice(8, 10));
}

function longDate(date: string): string {
    return new Date(`${date}T12:00:00`).toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
}
</script>

<template>
    <AppLayout title="Calendário">
        <div class="mx-auto flex max-w-5xl flex-col gap-4">
            <div class="flex flex-wrap items-center gap-2">
                <Button icon="pi pi-chevron-left" text rounded aria-label="Mês anterior" @click="shift(-1)" />
                <h2 class="min-w-40 text-center text-lg font-semibold capitalize">{{ title }}</h2>
                <Button icon="pi pi-chevron-right" text rounded aria-label="Próximo mês" @click="shift(1)" />
                <div class="ml-auto flex flex-wrap items-center gap-2">
                    <SelectButton
                        :model-value="escopo"
                        :options="escopos"
                        option-label="label"
                        option-value="value"
                        :allow-empty="false"
                        size="small"
                        @update:model-value="(v: string) => visit({ escopo: v })"
                    />
                    <Select
                        v-if="escopo === 'compativeis' && profiles.length > 1"
                        :model-value="profile?.id"
                        :options="profiles"
                        option-label="nome"
                        option-value="id"
                        size="small"
                        aria-label="Perfil de filtro"
                        @update:model-value="(v: number) => visit({ perfil: v })"
                    />
                </div>
            </div>

            <div class="flex flex-wrap gap-3 text-xs">
                <span v-for="(cls, kind) in KIND_CLASS" :key="kind" class="rounded px-2 py-0.5" :class="cls">
                    {{ KIND_SHORT[kind] }}
                </span>
            </div>

            <!-- Grade mensal (desktop) -->
            <div class="hidden overflow-hidden rounded-xl border border-surface-200 md:block dark:border-surface-800">
                <div
                    class="grid grid-cols-7 bg-surface-50 text-center text-xs font-medium text-surface-500 dark:bg-surface-800"
                >
                    <div v-for="w in WEEKDAYS" :key="w" class="py-2">{{ w }}</div>
                </div>
                <div
                    v-for="(week, i) in weeks"
                    :key="i"
                    class="grid grid-cols-7 border-t border-surface-200 dark:border-surface-800"
                >
                    <div
                        v-for="(day, j) in week"
                        :key="j"
                        class="min-h-28 border-l border-surface-200 p-1.5 first:border-l-0 dark:border-surface-800"
                        :class="{ 'bg-surface-50/60 dark:bg-surface-900/40': !day }"
                    >
                        <template v-if="day">
                            <span
                                class="inline-flex size-6 items-center justify-center rounded-full text-xs"
                                :class="
                                    day === today
                                        ? 'bg-primary font-semibold text-primary-contrast'
                                        : 'text-surface-500'
                                "
                            >
                                {{ dayNumber(day) }}
                            </span>
                            <ul class="mt-1 flex flex-col gap-1">
                                <li v-for="(e, k) in byDate[day] ?? []" :key="k">
                                    <Link
                                        :href="route('concursos.show', e.concurso.id)"
                                        class="block truncate rounded px-1.5 py-0.5 text-xs hover:opacity-80"
                                        :class="KIND_CLASS[e.kind]"
                                        :title="`${e.label}: ${e.concurso.orgao}`"
                                    >
                                        <i v-if="e.concurso.prioritario" class="pi pi-star-fill mr-0.5 text-[10px]" />
                                        {{ KIND_SHORT[e.kind] }} · {{ e.concurso.orgao }}
                                    </Link>
                                </li>
                            </ul>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Lista por dia (celular) -->
            <div class="flex flex-col gap-4 md:hidden">
                <p v-if="!daysWithEvents.length" class="py-10 text-center text-sm text-surface-500">Nada neste mês.</p>
                <section v-for="day in daysWithEvents" :key="day">
                    <h3 class="mb-1.5 text-sm font-semibold capitalize" :class="{ 'text-primary': day === today }">
                        {{ longDate(day) }}
                    </h3>
                    <ul class="flex flex-col gap-1.5">
                        <li v-for="(e, k) in byDate[day]" :key="k">
                            <Link
                                :href="route('concursos.show', e.concurso.id)"
                                class="flex items-center gap-2 rounded-lg border border-surface-200 p-2.5 dark:border-surface-800"
                            >
                                <span class="shrink-0 rounded px-1.5 py-0.5 text-xs" :class="KIND_CLASS[e.kind]">
                                    {{ KIND_SHORT[e.kind] }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium">{{ e.concurso.orgao }}</span>
                                    <span class="block truncate text-xs text-surface-500">
                                        {{ e.concurso.municipio ? `${e.concurso.municipio} · ` : ''
                                        }}{{ e.concurso.uf ?? 'Nacional' }}
                                    </span>
                                </span>
                                <i v-if="e.concurso.prioritario" class="pi pi-star-fill text-xs text-amber-500" />
                            </Link>
                        </li>
                    </ul>
                </section>
            </div>
            <p v-if="events.length" class="hidden text-center text-xs text-surface-500 md:block">
                {{ events.length }} evento(s) no mês.
            </p>
            <p v-else class="hidden py-6 text-center text-sm text-surface-500 md:block">Nada neste mês.</p>
        </div>
    </AppLayout>
</template>
