<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { ref } from 'vue';

import FieldError from '@/Components/FieldError.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { money } from '@/lib/money';

interface CargoForm {
    id: number | null;
    nome: string;
    escolaridade: string | null;
    formacao: string | null;
    vagas: number | null;
    cadastro_reserva: boolean;
    salario_base: number | null;
    remuneracao_total: number | null;
    salario_faixa?: [number | null, number | null] | null;
    jornada: string | null;
    remove: boolean;
}

interface Suggestion {
    id: number;
    provider: string;
    model: string | null;
    payload: {
        cargos?: {
            nome: string;
            vagas: number | null;
            escolaridade: string | null;
            salario_base_reais: number | null;
            remuneracao_total_reais: number | null;
        }[];
        inscricao_inicio?: string | null;
        inscricao_fim?: string | null;
        data_prova?: string | null;
        observacoes?: string | null;
        _meta?: { truncated?: boolean; input?: string };
    };
    auto_applied: boolean;
    conflicts: { campo: string; cargo: string | null; atual: string | null; sugerido: string | null }[];
    created_at: string;
}

const props = defineProps<{
    concurso: {
        id: number;
        orgao: string;
        titulo: string;
        uf: string | null;
        municipio: string | null;
        banca: string | null;
        status_label: string;
        review_reasons: string[];
        reviewed_at: string | null;
        url_pagina: string | null;
        form: {
            inscricao_inicio: string | null;
            inscricao_fim: string | null;
            data_prova: string | null;
            numero_edital: string | null;
            vagas_total: number | null;
            mark_reviewed: boolean;
            cargos: CargoForm[];
        };
        documents: {
            id: number;
            tipo: string;
            titulo: string | null;
            url: string;
            status: string;
            error: string | null;
            extractor: string | null;
            excerpt: string | null;
            text_length: number;
        }[];
        sources: { nome: string; url: string }[];
        suggestions: Suggestion[];
    };
    escolaridades: { value: string; label: string }[];
    formacoes: { value: string; label: string }[];
}>();

const form = useForm({ ...props.concurso.form, cargos: props.concurso.form.cargos.map((c) => ({ ...c })) });
const openDoc = ref<number | null>(null);

function addCargo(): void {
    form.cargos.push({
        id: null,
        nome: '',
        escolaridade: null,
        formacao: null,
        vagas: null,
        cadastro_reserva: false,
        salario_base: null,
        remuneracao_total: null,
        jornada: null,
        remove: false,
    });
}

function save(): void {
    form.transform((d) => ({
        ...d,
        cargos: d.cargos.map((c) => {
            const copy = { ...c };
            delete copy.salario_faixa; // só exibição
            return copy;
        }),
    })).put(route('admin.review.update', props.concurso.id), { preserveScroll: true });
}

function reprocess(id: number): void {
    router.post(route('admin.documents.reprocess', id), {}, { preserveScroll: true });
}

function applySuggestion(id: number): void {
    router.post(route('admin.suggestions.apply', id), {}, { preserveScroll: true });
}

function rejectSuggestion(id: number): void {
    router.post(route('admin.suggestions.reject', id), {}, { preserveScroll: true });
}

function cargoError(i: number, field: string): string | undefined {
    return (form.errors as Record<string, string>)[`cargos.${i}.${field}`];
}
</script>

<template>
    <AppLayout title="Revisar concurso">
        <template #actions>
            <Link
                :href="route('concursos.show', concurso.id)"
                class="inline-flex items-center gap-1 text-sm text-primary hover:underline"
            >
                Ver página <i class="pi pi-external-link text-xs" />
            </Link>
        </template>

        <div class="fields-raised mx-auto flex max-w-5xl flex-col gap-4 pb-4">
            <Link
                :href="route('admin.review.index')"
                class="inline-flex w-fit items-center gap-1 text-sm text-surface-500 hover:text-primary"
            >
                <i class="pi pi-arrow-left text-xs" /> Fila de revisão
            </Link>

            <header class="card p-4 sm:p-5">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-medium tracking-wide text-surface-500 uppercase">
                            #{{ concurso.id }} · {{ concurso.status_label }}
                        </p>
                        <h2 class="mt-1 text-lg font-semibold">{{ concurso.orgao }}</h2>
                        <p class="text-sm text-surface-600 dark:text-surface-300">{{ concurso.titulo }}</p>
                    </div>
                    <Tag v-if="concurso.reviewed_at" value="Revisado" icon="pi pi-check" severity="success" />
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                    <span class="meta-chip">
                        <i class="pi pi-map-marker" />
                        {{ concurso.municipio ? `${concurso.municipio}/` : '' }}{{ concurso.uf ?? 'Nacional' }}
                    </span>
                    <span v-if="concurso.banca" class="meta-chip"
                        ><i class="pi pi-building" />{{ concurso.banca }}</span
                    >
                    <Tag
                        v-for="r in concurso.review_reasons"
                        :key="r"
                        :value="r"
                        icon="pi pi-flag"
                        severity="warn"
                        class="!text-xs"
                    />
                </div>
            </header>

            <!-- Sugestões (LLM) -->
            <section
                v-for="s in concurso.suggestions"
                :key="s.id"
                class="card border-l-4 !border-l-violet-500 p-4 dark:!border-l-violet-400"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <span class="section-icon bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">
                        <i class="pi pi-sparkles" />
                    </span>
                    <div class="min-w-0">
                        <h3 class="font-semibold">Sugestão da extração automática</h3>
                        <p class="text-xs text-surface-500">{{ s.provider }} {{ s.model }}</p>
                    </div>
                    <div class="ml-auto flex gap-2">
                        <Button
                            label="Descartar"
                            icon="pi pi-times"
                            size="small"
                            text
                            severity="secondary"
                            @click="rejectSuggestion(s.id)"
                        />
                        <Button label="Aplicar" icon="pi pi-check" size="small" @click="applySuggestion(s.id)" />
                    </div>
                </div>
                <Message v-if="s.payload._meta?.truncated" severity="warn" size="small" class="mt-3">
                    O edital é longo e só o começo do texto foi enviado. Confira os cargos do fim do quadro.
                </Message>
                <p v-if="s.auto_applied" class="mt-3 text-xs text-surface-600 dark:text-surface-300">
                    <i class="pi pi-check-circle mr-1 text-emerald-500" />O que não conflitava com a leitura do edital
                    já foi aplicado{{ s.payload._meta?.input === 'pdf' ? ' (lido direto do PDF)' : '' }}. Falta decidir
                    só as divergências abaixo.
                </p>
                <div
                    v-if="s.conflicts.length"
                    class="mt-3 overflow-x-auto rounded-lg border border-surface-200 dark:border-surface-700"
                >
                    <table class="w-full text-left text-xs">
                        <thead class="bg-surface-50 text-surface-500 dark:bg-surface-800/60 dark:text-surface-400">
                            <tr>
                                <th class="px-3 py-2 font-medium">Divergência</th>
                                <th class="px-3 py-2 font-medium">Leitura do edital</th>
                                <th class="px-3 py-2 font-medium">Sugestão da IA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(c, i) in s.conflicts"
                                :key="i"
                                class="border-t border-surface-200 dark:border-surface-700"
                            >
                                <td class="px-3 py-2">
                                    {{ c.campo }}<span v-if="c.cargo" class="text-surface-500"> · {{ c.cargo }}</span>
                                </td>
                                <td class="px-3 py-2 text-surface-600 dark:text-surface-300">{{ c.atual ?? '—' }}</td>
                                <td class="px-3 py-2 font-medium text-violet-700 dark:text-violet-300">
                                    {{ c.sugerido ?? '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="s.conflicts.length" class="mt-1.5 text-xs text-surface-500">
                    "Aplicar" usa a sugestão da IA em todas as divergências; "Descartar" mantém a leitura do edital.
                </p>
                <div class="mt-3 flex flex-wrap gap-2 text-xs">
                    <span class="meta-chip">
                        <i class="pi pi-calendar" />Inscrições {{ s.payload.inscricao_inicio ?? '?' }} a
                        {{ s.payload.inscricao_fim ?? '?' }}
                    </span>
                    <span class="meta-chip"><i class="pi pi-pencil" />Prova {{ s.payload.data_prova ?? '?' }}</span>
                </div>
                <ul v-if="s.payload.cargos?.length" class="mt-3 grid gap-1.5 text-sm sm:grid-cols-2">
                    <li v-for="(c, i) in s.payload.cargos" :key="i" class="inner-panel px-3 py-2">
                        <span class="font-medium">{{ c.nome }}</span>
                        <span class="block text-xs text-surface-500">
                            {{ c.escolaridade ?? 'escolaridade ?' }} ·
                            {{
                                (c.remuneracao_total_reais ?? c.salario_base_reais)
                                    ? money(Math.round((c.remuneracao_total_reais ?? c.salario_base_reais ?? 0) * 100))
                                    : 'salário ?'
                            }}<template v-if="c.vagas !== null"> · {{ c.vagas }} vaga(s)</template>
                        </span>
                    </li>
                </ul>
                <p v-if="s.payload.observacoes" class="mt-2 text-xs text-surface-500 italic">
                    {{ s.payload.observacoes }}
                </p>
            </section>

            <form class="flex flex-col gap-4" @submit.prevent="save">
                <section class="card p-4 sm:p-5">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="section-icon"><i class="pi pi-calendar" /></span>
                        <div>
                            <h3 class="font-semibold">Datas e edital</h3>
                            <p class="text-xs text-surface-500">Valem sobre o que as fontes informarem.</p>
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="field-label" for="ini">Início das inscrições</label>
                            <InputText id="ini" v-model="form.inscricao_inicio" type="date" fluid />
                            <FieldError :message="form.errors.inscricao_inicio" />
                        </div>
                        <div>
                            <label class="field-label" for="fim">Fim das inscrições</label>
                            <InputText id="fim" v-model="form.inscricao_fim" type="date" fluid />
                            <FieldError :message="form.errors.inscricao_fim" />
                        </div>
                        <div>
                            <label class="field-label" for="prova">Data da prova</label>
                            <InputText id="prova" v-model="form.data_prova" type="date" fluid />
                        </div>
                        <div>
                            <label class="field-label" for="edital">Nº do edital</label>
                            <InputText id="edital" v-model="form.numero_edital" placeholder="01/2026" fluid />
                        </div>
                        <div>
                            <label class="field-label" for="vagas">Vagas (total)</label>
                            <InputNumber v-model="form.vagas_total" input-id="vagas" :min="0" fluid />
                        </div>
                    </div>
                </section>

                <section class="card p-4 sm:p-5">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="section-icon"><i class="pi pi-briefcase" /></span>
                        <div>
                            <h3 class="font-semibold">Cargos</h3>
                            <p class="text-xs text-surface-500">
                                {{ form.cargos.filter((c) => !c.remove).length }} de {{ form.cargos.length }} ficam
                            </p>
                        </div>
                        <Button
                            label="Adicionar cargo"
                            icon="pi pi-plus"
                            size="small"
                            outlined
                            class="ml-auto"
                            type="button"
                            @click="addCargo"
                        />
                    </div>
                    <FieldError :message="form.errors.cargos" />
                    <div class="flex flex-col gap-3">
                        <div
                            v-for="(c, i) in form.cargos"
                            :key="i"
                            class="inner-panel grid gap-3 p-3 sm:grid-cols-6"
                            :class="{
                                '!border-red-300 !bg-red-50/70 dark:!border-red-500/40 dark:!bg-red-500/10': c.remove,
                            }"
                        >
                            <div class="flex items-center gap-2 sm:col-span-6">
                                <span class="text-xs font-semibold tracking-wide text-surface-500 uppercase">
                                    Cargo {{ i + 1 }}
                                </span>
                                <Tag v-if="c.id === null" value="Novo" severity="info" class="!text-xs" />
                                <Tag v-if="c.remove" value="Será removido" severity="danger" class="!text-xs" />
                                <label
                                    class="ml-auto flex cursor-pointer items-center gap-1.5 text-sm text-red-600 dark:text-red-400"
                                >
                                    <Checkbox v-model="c.remove" binary /> Remover
                                </label>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="field-label" :for="`cargo-nome-${i}`">Nome</label>
                                <InputText
                                    :id="`cargo-nome-${i}`"
                                    v-model="c.nome"
                                    fluid
                                    placeholder="Nome do cargo"
                                    :disabled="c.remove"
                                />
                                <FieldError :message="cargoError(i, 'nome')" />
                            </div>
                            <div class="sm:col-span-1">
                                <label class="field-label" :for="`cargo-esc-${i}`">Escolaridade</label>
                                <Select
                                    v-model="c.escolaridade"
                                    :label-id="`cargo-esc-${i}`"
                                    :options="escolaridades"
                                    option-label="label"
                                    option-value="value"
                                    placeholder="—"
                                    show-clear
                                    fluid
                                    :disabled="c.remove"
                                />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="field-label" :for="`cargo-form-${i}`">Formação</label>
                                <Select
                                    v-model="c.formacao"
                                    :label-id="`cargo-form-${i}`"
                                    :options="formacoes"
                                    option-label="label"
                                    option-value="value"
                                    placeholder="—"
                                    show-clear
                                    fluid
                                    :disabled="c.remove"
                                />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="field-label" :for="`cargo-venc-${i}`">Vencimento</label>
                                <InputNumber
                                    v-model="c.salario_base"
                                    :input-id="`cargo-venc-${i}`"
                                    mode="currency"
                                    currency="BRL"
                                    locale="pt-BR"
                                    fluid
                                    :disabled="c.remove"
                                />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="field-label" :for="`cargo-rem-${i}`">Remuneração total</label>
                                <InputNumber
                                    v-model="c.remuneracao_total"
                                    :input-id="`cargo-rem-${i}`"
                                    mode="currency"
                                    currency="BRL"
                                    locale="pt-BR"
                                    fluid
                                    :disabled="c.remove"
                                />
                            </div>
                            <div>
                                <label class="field-label" :for="`cargo-vagas-${i}`">Vagas</label>
                                <InputNumber
                                    v-model="c.vagas"
                                    :input-id="`cargo-vagas-${i}`"
                                    :min="0"
                                    fluid
                                    :disabled="c.remove"
                                />
                            </div>
                            <div>
                                <label class="field-label" :for="`cargo-jornada-${i}`">Jornada</label>
                                <InputText
                                    :id="`cargo-jornada-${i}`"
                                    v-model="c.jornada"
                                    placeholder="40h"
                                    fluid
                                    :disabled="c.remove"
                                />
                            </div>
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm sm:col-span-6">
                                <label class="flex cursor-pointer items-center gap-1.5">
                                    <Checkbox v-model="c.cadastro_reserva" binary :disabled="c.remove" /> Cadastro
                                    reserva
                                </label>
                                <span v-if="c.salario_faixa" class="text-xs text-surface-500">
                                    <i class="pi pi-info-circle mr-1" />Estimado pela faixa do concurso:
                                    {{ money(c.salario_faixa[0]) }} – {{ money(c.salario_faixa[1]) }}
                                </span>
                            </div>
                        </div>
                        <p v-if="!form.cargos.length" class="py-6 text-center text-sm text-surface-500">
                            Nenhum cargo. Use "Adicionar cargo".
                        </p>
                    </div>
                </section>

                <div
                    class="card sticky bottom-3 z-10 flex flex-wrap items-center justify-end gap-3 p-3 shadow-lg shadow-black/5 dark:shadow-black/40"
                >
                    <span v-if="form.isDirty" class="mr-auto text-xs text-amber-600 dark:text-amber-400">
                        <i class="pi pi-circle-fill mr-1 text-[0.5rem]" />Alterações não salvas
                    </span>
                    <label class="flex cursor-pointer items-center gap-2 text-sm">
                        <Checkbox v-model="form.mark_reviewed" binary /> Marcar como revisado (sai da fila)
                    </label>
                    <Button type="submit" label="Salvar revisão" icon="pi pi-save" :loading="form.processing" />
                </div>
            </form>

            <!-- Documentos e fontes -->
            <section class="card p-4 sm:p-5">
                <div class="mb-4 flex items-center gap-3">
                    <span class="section-icon"><i class="pi pi-file-pdf" /></span>
                    <h3 class="font-semibold">Documentos</h3>
                </div>
                <p v-if="!concurso.documents.length" class="text-sm text-surface-500">Nenhum documento vinculado.</p>
                <ul class="flex flex-col gap-2">
                    <li v-for="d in concurso.documents" :key="d.id" class="inner-panel p-3">
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <Tag :value="d.tipo" severity="secondary" class="!text-xs" />
                            <a
                                :href="d.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="min-w-0 flex-1 truncate text-primary hover:underline"
                            >
                                {{ d.titulo ?? d.url }}
                            </a>
                            <span class="text-xs text-surface-500"
                                >{{ d.status }}{{ d.extractor ? ` · ${d.extractor}` : '' }}</span
                            >
                            <Button
                                v-if="d.excerpt"
                                :label="openDoc === d.id ? 'Ocultar texto' : 'Ver texto'"
                                :icon="openDoc === d.id ? 'pi pi-eye-slash' : 'pi pi-eye'"
                                size="small"
                                text
                                @click="openDoc = openDoc === d.id ? null : d.id"
                            />
                            <Button
                                label="Reprocessar"
                                icon="pi pi-refresh"
                                size="small"
                                text
                                severity="secondary"
                                @click="reprocess(d.id)"
                            />
                        </div>
                        <p v-if="d.error" class="mt-2 text-xs text-red-600 dark:text-red-400">
                            <i class="pi pi-exclamation-triangle mr-1" />{{ d.error }}
                        </p>
                        <pre
                            v-if="openDoc === d.id && d.excerpt"
                            class="mt-3 max-h-96 overflow-auto rounded-lg border border-surface-200 bg-surface-0 p-3 font-mono text-xs leading-relaxed whitespace-pre-wrap text-surface-700 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-200"
                            >{{ d.excerpt }}</pre>
                        <p
                            v-if="openDoc === d.id && d.text_length > (d.excerpt?.length ?? 0)"
                            class="mt-1 text-xs text-surface-500"
                        >
                            Mostrando o começo do texto ({{ d.excerpt?.length }} de {{ d.text_length }} caracteres).
                        </p>
                    </li>
                </ul>

                <div class="mt-5 mb-3 flex items-center gap-3">
                    <span class="section-icon"><i class="pi pi-link" /></span>
                    <h3 class="font-semibold">Fontes</h3>
                </div>
                <p v-if="!concurso.sources.length" class="text-sm text-surface-500">Nenhuma fonte vinculada.</p>
                <ul class="flex flex-wrap gap-2 text-sm">
                    <li v-for="(s, i) in concurso.sources" :key="i">
                        <a
                            :href="s.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="meta-chip !text-sm text-primary hover:border-primary"
                        >
                            <i class="pi pi-external-link text-xs" />{{ s.nome }}
                        </a>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
@reference '../../../../css/app.css';

/* Ícone redondo no título de cada seção. */
.section-icon {
    @apply inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-600 dark:bg-primary-500/15 dark:text-primary-300;
}

/* Painel dentro do cartão (cargo, documento): um tom acima do cartão no escuro. */
.inner-panel {
    @apply rounded-xl border border-surface-200 bg-surface-50 dark:border-surface-700/70 dark:bg-surface-800/40;
}

.field-label {
    @apply mb-1 block text-xs font-medium text-surface-600 dark:text-surface-300;
}

.meta-chip {
    @apply inline-flex items-center gap-1.5 rounded-full border border-surface-200 bg-surface-50 px-2.5 py-1 text-surface-600 dark:border-surface-700 dark:bg-surface-800/60 dark:text-surface-300;
}
</style>
