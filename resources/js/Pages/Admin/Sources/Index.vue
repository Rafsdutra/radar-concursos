<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import ToggleSwitch from 'primevue/toggleswitch';
import { ref } from 'vue';

import SourceStatusTag from '@/Components/SourceStatusTag.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatFrequency, formatRelative } from '@/lib/format';
import type { SourceRow } from '@/types/sources';

defineProps<{ sources: SourceRow[] }>();

const busy = ref<number | null>(null);

function runNow(source: SourceRow): void {
    busy.value = source.id;
    router.post(
        route('admin.sources.run', source.id),
        {},
        { preserveScroll: true, onFinish: () => (busy.value = null) },
    );
}

function toggle(source: SourceRow, ativa: boolean): void {
    router.patch(route('admin.sources.toggle', source.id), { ativa }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Fontes">
        <ul class="grid gap-3 lg:grid-cols-2">
            <li
                v-for="s in sources"
                :key="s.id"
                class="flex flex-col gap-3 rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <Link :href="route('admin.sources.show', s.id)" class="font-medium hover:underline">
                            {{ s.nome }}
                        </Link>
                        <p class="text-xs text-surface-500">
                            {{ s.tipo_label }} · {{ formatFrequency(s.frequencia_minutos) }} ·
                            {{ s.concursos_count }} concurso(s)
                        </p>
                    </div>
                    <SourceStatusTag :source="s" />
                </div>

                <dl class="grid grid-cols-2 gap-2 text-xs">
                    <div>
                        <dt class="text-surface-500">Última execução</dt>
                        <dd>{{ formatRelative(s.last_run_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-surface-500">Último sucesso</dt>
                        <dd>{{ formatRelative(s.last_success_at) }}</dd>
                    </div>
                </dl>

                <p v-if="s.disabled_reason" class="text-xs text-amber-600 dark:text-amber-400">
                    <i class="pi pi-info-circle mr-1" />{{ s.disabled_reason }}
                </p>
                <p v-else-if="s.last_error" class="line-clamp-2 text-xs text-red-500">
                    <i class="pi pi-exclamation-triangle mr-1" />{{ s.last_error }}
                </p>

                <div
                    class="mt-auto flex items-center justify-between gap-2 border-t border-surface-100 pt-3 dark:border-surface-800"
                >
                    <label class="flex items-center gap-2 text-sm">
                        <ToggleSwitch
                            :model-value="s.ativa"
                            :disabled="!s.implemented"
                            @update:model-value="(v: boolean) => toggle(s, v)"
                        />
                        Ativa
                    </label>
                    <div class="flex gap-1">
                        <Button
                            label="Execuções"
                            icon="pi pi-list"
                            text
                            size="small"
                            @click="router.visit(route('admin.sources.show', s.id))"
                        />
                        <Button
                            label="Rodar agora"
                            icon="pi pi-play"
                            size="small"
                            :disabled="!s.implemented"
                            :loading="busy === s.id"
                            @click="runNow(s)"
                        />
                    </div>
                </div>
            </li>
        </ul>
    </AppLayout>
</template>
