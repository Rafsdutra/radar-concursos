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
            <Link :href="route('concursos.show', concurso.id)" class="text-sm text-primary hover:underline"
                >Ver página</Link
            >
        </template>

        <div class="mx-auto flex max-w-5xl flex-col gap-4">
            <header>
                <h2 class="text-lg font-semibold">{{ concurso.orgao }}</h2>
                <p class="text-sm text-surface-600 dark:text-surface-300">{{ concurso.titulo }}</p>
                <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-surface-500">
                    {{ concurso.municipio ? `${concurso.municipio} · ` : '' }}{{ concurso.uf ?? 'Nacional' }} ·
                    {{ concurso.status_label }}<template v-if="concurso.banca"> · {{ concurso.banca }}</template>
                    <Tag
                        v-for="r in concurso.review_reasons"
                        :key="r"
                        :value="r"
                        severity="secondary"
                        class="!text-xs"
                    />
                    <Tag v-if="concurso.reviewed_at" value="Revisado" severity="success" class="!text-xs" />
                </p>
            </header>

            <!-- Sugestões (LLM) -->
            <section
                v-for="s in concurso.suggestions"
                :key="s.id"
                class="rounded-xl border border-violet-300 bg-violet-50 p-3 dark:border-violet-800 dark:bg-violet-950/30"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <i class="pi pi-sparkles text-violet-600" />
                    <span class="font-medium">Sugestão da extração automática</span>
                    <span class="text-xs text-surface-500">{{ s.provider }} {{ s.model }}</span>
                    <div class="ml-auto flex gap-2">
                        <Button label="Aplicar" icon="pi pi-check" size="small" @click="applySuggestion(s.id)" />
                        <Button
                            label="Descartar"
                            icon="pi pi-times"
                            size="small"
                            text
                            severity="secondary"
                            @click="rejectSuggestion(s.id)"
                        />
                    </div>
                </div>
                <Message v-if="s.payload._meta?.truncated" severity="warn" size="small" class="mt-2">
                    O edital é longo e só o começo do texto foi enviado. Confira os cargos do fim do quadro.
                </Message>
                <p v-if="s.auto_applied" class="mt-2 text-xs text-surface-600 dark:text-surface-300">
                    <i class="pi pi-check-circle mr-1 text-emerald-600" />O que não conflitava com a leitura do edital
                    já foi aplicado{{ s.payload._meta?.input === 'pdf' ? ' (lido direto do PDF)' : '' }}. Falta decidir
                    só as divergências abaixo.
                </p>
                <div v-if="s.conflicts.length" class="mt-2 overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-surface-500">
                            <tr>
                                <th class="py-1 pr-3 font-medium">Divergência</th>
                                <th class="py-1 pr-3 font-medium">Leitura do edital</th>
                                <th class="py-1 font-medium">Sugestão da IA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(c, i) in s.conflicts"
                                :key="i"
                                class="border-t border-violet-200 dark:border-violet-900"
                            >
                                <td class="py-1 pr-3">
                                    {{ c.campo }}<span v-if="c.cargo" class="text-surface-500"> · {{ c.cargo }}</span>
                                </td>
                                <td class="py-1 pr-3">{{ c.atual ?? '—' }}</td>
                                <td class="py-1 font-medium">{{ c.sugerido ?? '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="mt-1 text-xs text-surface-500">
                        "Aplicar" usa a sugestão da IA em todas as divergências; "Descartar" mantém a leitura do edital.
                    </p>
                </div>
                <p class="mt-2 text-xs text-surface-600 dark:text-surface-300">
                    Inscrições: {{ s.payload.inscricao_inicio ?? '?' }} a {{ s.payload.inscricao_fim ?? '?' }} · Prova:
                    {{ s.payload.data_prova ?? '?' }}
                </p>
                <ul class="mt-1 text-sm">
                    <li v-for="(c, i) in s.payload.cargos ?? []" :key="i">
                        {{ c.nome }} — {{ c.escolaridade ?? '?' }} ·
                        {{
                            (c.remuneracao_total_reais ?? c.salario_base_reais)
                                ? money(Math.round((c.remuneracao_total_reais ?? c.salario_base_reais ?? 0) * 100))
                                : 'salário ?'
                        }}
                        <span v-if="c.vagas !== null" class="text-surface-500"> · {{ c.vagas }} vaga(s)</span>
                    </li>
                </ul>
                <p v-if="s.payload.observacoes" class="mt-1 text-xs text-surface-500 italic">
                    {{ s.payload.observacoes }}
                </p>
            </section>

            <form class="flex flex-col gap-4" @submit.prevent="save">
                <section
                    class="grid gap-3 rounded-xl border border-surface-200 p-4 sm:grid-cols-3 dark:border-surface-800"
                >
                    <div>
                        <label class="mb-1 block text-sm font-medium" for="ini">Início das inscrições</label>
                        <InputText id="ini" v-model="form.inscricao_inicio" type="date" fluid />
                        <FieldError :message="form.errors.inscricao_inicio" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium" for="fim">Fim das inscrições</label>
                        <InputText id="fim" v-model="form.inscricao_fim" type="date" fluid />
                        <FieldError :message="form.errors.inscricao_fim" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium" for="prova">Data da prova</label>
                        <InputText id="prova" v-model="form.data_prova" type="date" fluid />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium" for="edital">Nº do edital</label>
                        <InputText id="edital" v-model="form.numero_edital" fluid />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium" for="vagas">Vagas (total)</label>
                        <InputNumber v-model="form.vagas_total" input-id="vagas" :min="0" fluid />
                    </div>
                </section>

                <section class="rounded-xl border border-surface-200 p-4 dark:border-surface-800">
                    <div class="mb-3 flex items-center">
                        <h3 class="font-medium">Cargos</h3>
                        <Button
                            label="Adicionar cargo"
                            icon="pi pi-plus"
                            size="small"
                            text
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
                            class="grid gap-2 rounded-lg border border-surface-200 p-3 sm:grid-cols-6 dark:border-surface-700"
                            :class="{ 'opacity-50': c.remove }"
                        >
                            <div class="sm:col-span-3">
                                <InputText
                                    v-model="c.nome"
                                    fluid
                                    placeholder="Nome do cargo"
                                    :aria-label="`Nome do cargo ${i + 1}`"
                                />
                                <FieldError :message="cargoError(i, 'nome')" />
                            </div>
                            <Select
                                v-model="c.escolaridade"
                                :options="escolaridades"
                                option-label="label"
                                option-value="value"
                                placeholder="Escolaridade"
                                show-clear
                                class="sm:col-span-1"
                            />
                            <Select
                                v-model="c.formacao"
                                :options="formacoes"
                                option-label="label"
                                option-value="value"
                                placeholder="Formação"
                                show-clear
                                class="sm:col-span-2"
                            />
                            <InputNumber
                                v-model="c.salario_base"
                                mode="currency"
                                currency="BRL"
                                locale="pt-BR"
                                placeholder="Vencimento"
                                :aria-label="`Vencimento do cargo ${i + 1}`"
                                class="sm:col-span-2"
                                fluid
                            />
                            <InputNumber
                                v-model="c.remuneracao_total"
                                mode="currency"
                                currency="BRL"
                                locale="pt-BR"
                                placeholder="Remuneração total"
                                :aria-label="`Remuneração total do cargo ${i + 1}`"
                                class="sm:col-span-2"
                                fluid
                            />
                            <InputNumber
                                v-model="c.vagas"
                                :min="0"
                                placeholder="Vagas"
                                :aria-label="`Vagas do cargo ${i + 1}`"
                                fluid
                            />
                            <InputText
                                v-model="c.jornada"
                                placeholder="40h"
                                :aria-label="`Jornada do cargo ${i + 1}`"
                                fluid
                            />
                            <div class="flex items-center gap-4 text-sm sm:col-span-6">
                                <label class="flex items-center gap-1.5">
                                    <Checkbox v-model="c.cadastro_reserva" binary /> Cadastro reserva
                                </label>
                                <span v-if="c.salario_faixa" class="text-xs text-surface-500">
                                    Estimado pela faixa do concurso: {{ money(c.salario_faixa[0]) }} –
                                    {{ money(c.salario_faixa[1]) }}
                                </span>
                                <label class="ml-auto flex items-center gap-1.5 text-red-600">
                                    <Checkbox v-model="c.remove" binary /> Remover
                                </label>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox v-model="form.mark_reviewed" binary /> Marcar como revisado (sai da fila)
                    </label>
                    <Button type="submit" label="Salvar revisão" icon="pi pi-save" :loading="form.processing" />
                </div>
            </form>

            <!-- Documentos e fontes -->
            <section class="rounded-xl border border-surface-200 p-4 dark:border-surface-800">
                <h3 class="mb-2 font-medium">Documentos</h3>
                <p v-if="!concurso.documents.length" class="text-sm text-surface-500">Nenhum documento vinculado.</p>
                <ul class="flex flex-col gap-2">
                    <li
                        v-for="d in concurso.documents"
                        :key="d.id"
                        class="rounded-lg border border-surface-200 p-2 dark:border-surface-700"
                    >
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
                                size="small"
                                text
                                @click="openDoc = openDoc === d.id ? null : d.id"
                            />
                            <Button
                                label="Reprocessar"
                                icon="pi pi-refresh"
                                size="small"
                                text
                                @click="reprocess(d.id)"
                            />
                        </div>
                        <p v-if="d.error" class="mt-1 text-xs text-red-600">{{ d.error }}</p>
                        <pre
                            v-if="openDoc === d.id && d.excerpt"
                            class="mt-2 max-h-96 overflow-auto rounded bg-surface-50 p-2 text-xs whitespace-pre dark:bg-surface-900"
                            >{{ d.excerpt }}</pre>
                        <p
                            v-if="openDoc === d.id && d.text_length > (d.excerpt?.length ?? 0)"
                            class="mt-1 text-xs text-surface-500"
                        >
                            Mostrando o começo do texto ({{ d.excerpt?.length }} de {{ d.text_length }} caracteres).
                        </p>
                    </li>
                </ul>
                <h3 class="mt-4 mb-2 font-medium">Fontes</h3>
                <ul class="text-sm">
                    <li v-for="(s, i) in concurso.sources" :key="i">
                        <a
                            :href="s.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-primary hover:underline"
                            >{{ s.nome }}</a
                        >
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
