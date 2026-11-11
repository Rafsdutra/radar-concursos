<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Tag from 'primevue/tag';
import { ref } from 'vue';

import SourceStatusTag from '@/Components/SourceStatusTag.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateTime, formatDuration, formatFrequency } from '@/lib/format';
import type { SourceRow, SourceRunRow } from '@/types/sources';

const props = defineProps<{ source: SourceRow; runs: SourceRunRow[]; cobertura: Record<string, number> }>();

const expanded = ref<Record<number, boolean>>({});

const severity: Record<SourceRunRow['status'], string> = {
    running: 'info',
    success: 'success',
    partial: 'warn',
    failed: 'danger',
    skipped: 'secondary',
};

function runNow(): void {
    router.post(route('admin.sources.run', props.source.id), {}, { preserveScroll: true });
}

function refresh(): void {
    router.reload({ only: ['runs', 'source'] });
}
</script>

<template>
    <AppLayout :title="source.nome">
        <template #actions>
            <Button icon="pi pi-refresh" text rounded severity="secondary" aria-label="Atualizar" @click="refresh" />
        </template>

        <Link :href="route('admin.sources.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-primary">
            <i class="pi pi-arrow-left text-xs" /> Fontes
        </Link>

        <section
            class="mb-4 flex flex-col gap-3 rounded-xl border border-surface-200 bg-surface-0 p-4 md:flex-row md:items-center md:justify-between dark:border-surface-800 dark:bg-surface-900"
        >
            <div>
                <div class="flex items-center gap-2">
                    <SourceStatusTag :source="source" />
                    <span class="text-sm text-surface-500">
                        {{ source.tipo_label }} · {{ formatFrequency(source.frequencia_minutos) }}
                    </span>
                </div>
                <a
                    v-if="source.base_url"
                    :href="source.base_url"
                    target="_blank"
                    rel="noopener"
                    class="text-xs text-primary"
                >
                    {{ source.base_url }}
                </a>
                <p v-if="source.disabled_reason" class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                    {{ source.disabled_reason }}
                </p>
                <p v-if="Object.keys(cobertura).length" class="mt-1 text-xs text-surface-500">
                    Cobertura observada:
                    <span v-for="(n, uf) in cobertura" :key="uf" class="mr-2">{{ uf }}: {{ n }} município(s)</span>
                </p>
            </div>
            <Button label="Rodar agora" icon="pi pi-play" :disabled="!source.implemented" @click="runNow" />
        </section>

        <DataTable :value="runs" data-key="id" size="small" scrollable>
            <template #empty>Nenhuma execução ainda.</template>
            <Column header="Início">
                <template #body="{ data }">
                    <div class="whitespace-nowrap">{{ formatDateTime(data.started_at) }}</div>
                    <div class="text-xs text-surface-500">{{ data.trigger }}</div>
                </template>
            </Column>
            <Column header="Status">
                <template #body="{ data }">
                    <Tag :value="data.status_label" :severity="severity[data.status as SourceRunRow['status']]" />
                </template>
            </Column>
            <Column header="Lidos" field="items_read" />
            <Column header="Novos" field="items_new" />
            <Column header="Atualiz." field="items_updated" />
            <Column header="Pulados" field="items_skipped" />
            <Column header="Erros">
                <template #body="{ data }">
                    <button
                        v-if="data.errors_count > 0 || data.errors.length > 0"
                        type="button"
                        class="text-red-500 underline"
                        @click="expanded[data.id] = !expanded[data.id]"
                    >
                        {{ data.errors_count || data.errors.length }}
                    </button>
                    <span v-else>0</span>
                    <ul v-if="expanded[data.id]" class="mt-2 max-w-md space-y-1 text-xs">
                        <li v-for="(e, i) in data.errors" :key="i" class="break-words">
                            {{ e.message }}
                            <a v-if="e.url" :href="e.url" target="_blank" rel="noopener" class="text-primary">(link)</a>
                        </li>
                    </ul>
                </template>
            </Column>
            <Column header="Duração">
                <template #body="{ data }">{{ formatDuration(data.duration_ms) }}</template>
            </Column>
        </DataTable>
    </AppLayout>
</template>
