<script setup lang="ts">
import type { FormDataConvertible } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import Badge from 'primevue/badge';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Paginator, { type PageState } from 'primevue/paginator';
import Select from 'primevue/select';
import { computed, reactive, ref, watch } from 'vue';

import ConcursoCard from '@/Components/ConcursoCard.vue';
import ConcursoFilters, {
    type ConcursoFilterOptions,
    type ConcursoFilterValues,
} from '@/Components/ConcursoFilters.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { ConcursoCard as Card, MunicipioOption, Option, Paginated } from '@/types/concursos';

type Tab = ConcursoFilterValues['tab'];

const props = defineProps<{
    concursos: Paginated<Card>;
    filters: ConcursoFilterValues;
    counts: Record<Tab, number>;
    profile: { id: number; nome: string } | null;
    options: ConcursoFilterOptions;
}>();

const tabs: { value: Tab; label: string; hint: string }[] = [
    { value: 'padrao', label: 'Compatíveis', hint: 'Cargos que passam em todos os critérios do perfil' },
    {
        value: 'desconhecido',
        label: 'A confirmar',
        hint: 'Nada reprova, mas o salário ou a formação exigida do cargo não foram identificados',
    },
    { value: 'todos', label: 'Todos', hint: 'Sem o filtro de interesse' },
];

const ordens: Option[] = [
    { value: 'relevancia', label: 'TI primeiro, mais recentes' },
    { value: 'recentes', label: 'Mais recentes' },
    { value: 'prazo', label: 'Prazo de inscrição' },
    { value: 'salario', label: 'Maior salário' },
];

const FILTER_KEYS = [
    'uf',
    'municipio',
    'esfera',
    'escolaridade',
    'salario_min',
    'status',
    'prioritarios',
    'banca',
    'tipo',
    'prazo',
    'favoritos',
] as const;

const form = reactive<ConcursoFilterValues>({ ...props.filters });
const municipio = ref<MunicipioOption | null>(props.options.municipio);
const search = ref(props.filters.q ?? '');
const drawer = ref(false);

const activeCount = computed(
    () =>
        FILTER_KEYS.filter((k) => {
            const v = form[k];
            return Array.isArray(v) ? v.length > 0 : v !== undefined && v !== null && v !== false;
        }).length,
);

function clean(f: ConcursoFilterValues, page?: number): Record<string, FormDataConvertible> {
    const out: Record<string, FormDataConvertible> = {};
    for (const [k, v] of Object.entries(f)) {
        if (v === undefined || v === null || v === '' || v === false || (Array.isArray(v) && v.length === 0)) continue;
        if (k === 'tab' && v === 'padrao') continue;
        if (k === 'ordem' && v === 'relevancia') continue;
        out[k] = typeof v === 'boolean' ? 1 : v;
    }
    if (page && page > 1) out.page = page;
    return out;
}

function apply(page?: number): void {
    router.get(route('concursos.index'), clean(form, page), {
        preserveState: true,
        preserveScroll: page === undefined,
        replace: true,
        only: ['concursos', 'counts', 'filters', 'profile'],
    });
}

// Qualquer filtro (menos a busca, que tem debounce) recarrega na hora, voltando para a página 1.
watch(
    () => JSON.stringify({ ...form, q: undefined }),
    () => apply(),
);

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        form.q = value.trim() || undefined;
        apply();
    }, 400);
});

watch(municipio, (m) => (form.municipio = m?.ibge_id));

function onPage(e: PageState): void {
    apply(e.page + 1);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function clearFilters(): void {
    for (const k of FILTER_KEYS) {
        delete form[k];
    }
    municipio.value = null;
}
</script>

<template>
    <AppLayout title="Concursos">
        <div class="flex flex-col gap-3">
            <div class="flex gap-2">
                <IconField class="flex-1">
                    <InputIcon class="pi pi-search" />
                    <InputText
                        v-model="search"
                        type="search"
                        placeholder="Buscar órgão, cargo, cidade ou banca"
                        aria-label="Buscar concursos"
                        fluid
                    />
                </IconField>
                <Button
                    class="lg:hidden"
                    icon="pi pi-filter"
                    :label="activeCount ? `Filtros (${activeCount})` : 'Filtros'"
                    severity="secondary"
                    outlined
                    @click="drawer = true"
                />
            </div>

            <div class="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1" role="tablist" aria-label="Abas da listagem">
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    role="tab"
                    :aria-selected="form.tab === t.value"
                    :title="t.hint"
                    class="flex shrink-0 items-center gap-2 rounded-full px-3 py-1.5 text-sm transition-colors"
                    :class="
                        form.tab === t.value
                            ? 'bg-primary text-primary-contrast'
                            : 'bg-surface-100 text-surface-700 hover:bg-surface-200 dark:bg-surface-800 dark:text-surface-200 dark:hover:bg-surface-700'
                    "
                    @click="form.tab = t.value"
                >
                    {{ t.label }}
                    <Badge
                        :value="counts[t.value]"
                        :severity="form.tab === t.value ? 'contrast' : 'secondary'"
                        size="small"
                    />
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-sm text-surface-500">
                <span v-if="profile && form.tab !== 'todos'">
                    Perfil: <strong class="text-surface-700 dark:text-surface-200">{{ profile.nome }}</strong>
                </span>
                <span v-if="form.tab === 'desconhecido'" class="w-full text-xs sm:w-auto">
                    Salário ou formação exigida não identificados pela fonte; confira o edital.
                </span>
                <span class="ml-auto flex items-center gap-2">
                    <label for="ordem" class="hidden sm:inline">Ordenar:</label>
                    <Select
                        v-model="form.ordem"
                        input-id="ordem"
                        :options="ordens"
                        option-label="label"
                        option-value="value"
                        placeholder="TI primeiro, mais recentes"
                        size="small"
                    />
                </span>
            </div>

            <div class="flex gap-6">
                <aside class="hidden w-72 shrink-0 lg:block" aria-label="Filtros">
                    <div class="sticky top-20 max-h-[calc(100dvh-6rem)] overflow-y-auto pr-1">
                        <ConcursoFilters
                            v-model:form="form"
                            v-model:municipio="municipio"
                            :options="options"
                            id-prefix="side"
                            @clear="clearFilters"
                        />
                    </div>
                </aside>

                <div class="min-w-0 flex-1">
                    <div v-if="concursos.data.length" class="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                        <ConcursoCard v-for="c in concursos.data" :key="c.id" :concurso="c" />
                    </div>
                    <div
                        v-else
                        class="rounded-xl border border-dashed border-surface-300 p-10 text-center text-sm text-surface-500 dark:border-surface-700"
                    >
                        <i class="pi pi-inbox mb-2 text-3xl" />
                        <p>Nenhum concurso encontrado com esses filtros.</p>
                        <Button
                            v-if="activeCount"
                            label="Limpar filtros"
                            text
                            size="small"
                            class="mt-2"
                            @click="clearFilters"
                        />
                    </div>

                    <Paginator
                        v-if="concursos.last_page > 1"
                        class="mt-4"
                        :first="(concursos.current_page - 1) * concursos.per_page"
                        :rows="concursos.per_page"
                        :total-records="concursos.total"
                        template="PrevPageLink CurrentPageReport NextPageLink"
                        current-page-report-template="{first}–{last} de {totalRecords}"
                        @page="onPage"
                    />
                </div>
            </div>
        </div>

        <Drawer v-model:visible="drawer" header="Filtros" position="bottom" class="!h-[85dvh] lg:!hidden">
            <div class="flex flex-col gap-4 pb-6">
                <ConcursoFilters
                    v-model:form="form"
                    v-model:municipio="municipio"
                    :options="options"
                    id-prefix="drawer"
                    @clear="clearFilters"
                />
                <Button :label="`Ver ${counts[form.tab]} resultado(s)`" @click="drawer = false" />
            </div>
        </Drawer>
    </AppLayout>
</template>
