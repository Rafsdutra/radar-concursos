<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Paginator, { type PageState } from 'primevue/paginator';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import { computed, ref } from 'vue';

import FieldError from '@/Components/FieldError.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRelative } from '@/lib/format';
import type { Paginated } from '@/types/concursos';

interface Row {
    id: number;
    orgao: string;
    titulo: string;
    uf: string | null;
    status_label: string;
    review_reasons: string[];
    cargos_count: number;
    confianca: number;
    has_a_confirmar: boolean;
    prioritario: boolean;
    first_seen_at: string;
}

const props = defineProps<{
    concursos: Paginated<Row>;
    counts: Record<string, number>;
    motivo: string | null;
    esferas: { value: string; label: string }[];
    llm: { available: boolean; on: boolean; queued: number; submitted_today: number; daily_limit: number };
}>();

const llmSaving = ref(false);
function toggleLlm(ligada: boolean): void {
    router.patch(
        route('admin.llm.toggle'),
        { ligada },
        {
            preserveScroll: true,
            onStart: () => (llmSaving.value = true),
            onFinish: () => (llmSaving.value = false),
        },
    );
}

const REASONS: Record<string, string> = {
    salario_desconhecido: 'Salário',
    formacao_desconhecida: 'Formação',
    escolaridade_desconhecida: 'Escolaridade',
    cargos_nao_identificados: 'Cargos',
    baixa_confianca: 'Baixa confiança',
    com_sugestao: 'Com sugestão do LLM',
};

function filter(motivo: string | null): void {
    router.get(route('admin.review.index'), motivo ? { motivo } : {}, { preserveState: true });
}

function onPage(e: PageState): void {
    router.get(
        route('admin.review.index'),
        { ...(props.motivo ? { motivo: props.motivo } : {}), page: e.page + 1 },
        { preserveState: true },
    );
}

// Cadastro manual pela URL
const dialog = ref(false);
const mUrl = ref('');
const mOrgao = ref('');
const mUf = ref('RS');
const mMunicipio = ref('');
const mTitulo = ref('');
const mEsfera = ref<string | null>(null);
const sending = ref(false);
const page = usePage();
const errors = computed(() => page.props.errors);
const UFS = ['PR', 'SC', 'RS', 'MA'];

function submit(): void {
    router.post(
        route('admin.review.store'),
        {
            url: mUrl.value,
            orgao: mOrgao.value,
            uf: mUf.value,
            municipio: mMunicipio.value,
            titulo: mTitulo.value,
            esfera: mEsfera.value,
        },
        {
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
            onSuccess: () => (dialog.value = false),
        },
    );
}
</script>

<template>
    <AppLayout title="Revisão">
        <template #actions>
            <Button label="Cadastrar por URL" icon="pi pi-link" size="small" @click="dialog = true" />
        </template>

        <div class="mx-auto flex max-w-5xl flex-col gap-4">
            <p class="text-sm text-surface-500">
                Concursos com dados que a extração automática não identificou. A correção manual nunca é sobrescrita por
                coletas futuras.
            </p>

            <div
                class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-surface-200 p-3 dark:border-surface-800"
            >
                <label class="flex items-center gap-2 text-sm font-medium">
                    <ToggleSwitch
                        :model-value="llm.on"
                        :disabled="!llm.available || llmSaving"
                        @update:model-value="toggleLlm"
                    />
                    Leitura de editais por IA
                </label>
                <span v-if="!llm.available" class="text-xs text-surface-500">
                    Indisponível: o servidor não tem LLM_EXTRACTION_ENABLED=true e a chave da API.
                </span>
                <span v-else class="text-xs text-surface-500">
                    {{ llm.on ? 'Ligada' : 'Desligada: nada é enviado à API' }} · {{ llm.queued }} na fila ·
                    {{ llm.submitted_today }}/{{ llm.daily_limit }} enviados hoje
                </span>
            </div>

            <div class="flex flex-wrap gap-2">
                <Button
                    :label="`Todos (${counts.total ?? 0})`"
                    size="small"
                    :outlined="motivo !== null"
                    @click="filter(null)"
                />
                <Button
                    v-for="(label, key) in REASONS"
                    :key="key"
                    :label="`${label} (${counts[key] ?? 0})`"
                    size="small"
                    :outlined="motivo !== key"
                    severity="secondary"
                    @click="filter(key)"
                />
            </div>

            <p v-if="!concursos.data.length" class="py-12 text-center text-sm text-surface-500">Fila vazia. 🎉</p>

            <ul class="flex flex-col gap-2">
                <li v-for="c in concursos.data" :key="c.id">
                    <Link
                        :href="route('admin.review.show', c.id)"
                        class="flex flex-col gap-1 rounded-xl border border-surface-200 p-3 hover:bg-surface-50 dark:border-surface-800 dark:hover:bg-surface-800"
                    >
                        <span class="flex items-center gap-2">
                            <span class="min-w-0 flex-1 truncate font-medium">{{ c.orgao }}</span>
                            <i
                                v-if="c.prioritario"
                                class="pi pi-star-fill text-xs text-amber-500"
                                title="Área prioritária"
                            />
                            <span class="shrink-0 text-xs text-surface-500">{{ formatRelative(c.first_seen_at) }}</span>
                        </span>
                        <span class="truncate text-sm text-surface-600 dark:text-surface-300">{{ c.titulo }}</span>
                        <span class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="text-surface-500"
                                >{{ c.uf ?? 'Nacional' }} · {{ c.status_label }} · {{ c.cargos_count }} cargo(s)</span
                            >
                            <Tag v-if="c.has_a_confirmar" value="Na aba a confirmar" severity="warn" class="!text-xs" />
                            <Tag
                                v-for="r in c.review_reasons"
                                :key="r"
                                :value="REASONS[r] ?? r"
                                severity="secondary"
                                class="!text-xs"
                            />
                        </span>
                    </Link>
                </li>
            </ul>

            <Paginator
                v-if="concursos.last_page > 1"
                :first="(concursos.current_page - 1) * concursos.per_page"
                :rows="concursos.per_page"
                :total-records="concursos.total"
                template="PrevPageLink CurrentPageReport NextPageLink"
                current-page-report-template="{first}–{last} de {totalRecords}"
                @page="onPage"
            />
        </div>

        <Dialog v-model:visible="dialog" header="Cadastrar concurso pela URL" modal class="w-full max-w-lg">
            <form class="flex flex-col gap-3" @submit.prevent="submit">
                <p class="text-sm text-surface-500">
                    Cole o link do PDF do edital (ou da página do concurso). O sistema baixa, respeitando o robots.txt
                    do site, extrai os cargos e datas e abre a tela de conferência.
                </p>
                <div>
                    <label for="url" class="mb-1 block text-sm font-medium">URL</label>
                    <InputText id="url" v-model="mUrl" type="url" fluid placeholder="https://…/edital.pdf" />
                    <FieldError :message="errors.url" />
                </div>
                <div>
                    <label for="orgao" class="mb-1 block text-sm font-medium">Órgão</label>
                    <InputText id="orgao" v-model="mOrgao" fluid placeholder="Prefeitura Municipal de …" />
                    <FieldError :message="errors.orgao" />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label for="uf" class="mb-1 block text-sm font-medium">UF</label>
                        <Select id="uf" v-model="mUf" :options="UFS" fluid />
                        <FieldError :message="errors.uf" />
                    </div>
                    <div class="col-span-2">
                        <label for="municipio" class="mb-1 block text-sm font-medium">Município (opcional)</label>
                        <InputText id="municipio" v-model="mMunicipio" fluid />
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div class="col-span-2">
                        <label for="titulo" class="mb-1 block text-sm font-medium">Título (opcional)</label>
                        <InputText id="titulo" v-model="mTitulo" fluid />
                    </div>
                    <div>
                        <label for="esfera" class="mb-1 block text-sm font-medium">Esfera</label>
                        <Select
                            id="esfera"
                            v-model="mEsfera"
                            :options="esferas"
                            option-label="label"
                            option-value="value"
                            show-clear
                            placeholder="Auto"
                            fluid
                        />
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <Button label="Cancelar" text type="button" @click="dialog = false" />
                    <Button label="Baixar e extrair" icon="pi pi-download" type="submit" :loading="sending" />
                </div>
            </form>
        </Dialog>
    </AppLayout>
</template>
