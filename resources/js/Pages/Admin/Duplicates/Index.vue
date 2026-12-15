<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { reactive, ref } from 'vue';

import AppLayout from '@/Layouts/AppLayout.vue';
import type { DuplicatePair, DuplicateSide, TipoOption } from '@/types/duplicates';

const props = defineProps<{ pairs: DuplicatePair[]; tipos: TipoOption[] }>();

interface Choice {
    keep: number;
    tipo: string | null;
}

/** Por par: quem fica (o de mais fontes) e o tipo (o comum, ou escolha obrigatória quando discordam). */
function initialChoice(p: DuplicatePair): Choice {
    return { keep: p.b.fontes > p.a.fontes ? p.b.id : p.a.id, tipo: p.mesmo_tipo ? p.a.tipo : null };
}

const choices = reactive<Record<string, Choice>>(Object.fromEntries(props.pairs.map((p) => [p.key, initialChoice(p)])));

function choiceOf(p: DuplicatePair): Choice {
    choices[p.key] ??= initialChoice(p);
    return choices[p.key] as Choice;
}

const confirming = ref<string | null>(null);
const busy = ref<string | null>(null);

function absorbOf(p: DuplicatePair): number {
    return choiceOf(p).keep === p.a.id ? p.b.id : p.a.id;
}

function merge(p: DuplicatePair): void {
    const choice = choiceOf(p);
    busy.value = p.key;
    router.post(
        route('admin.duplicates.merge'),
        { keep: choice.keep, absorb: absorbOf(p), tipo: choice.tipo },
        { preserveScroll: true, onFinish: () => ((busy.value = null), (confirming.value = null)) },
    );
}

function dismiss(p: DuplicatePair): void {
    busy.value = p.key;
    router.post(
        route('admin.duplicates.dismiss'),
        { a: p.a.id, b: p.b.id },
        { preserveScroll: true, onFinish: () => (busy.value = null) },
    );
}

function date(iso: string | null): string {
    const m = iso?.match(/^\d{2}(\d{2})-(\d{2})-(\d{2})/);
    return m ? `${m[3]}/${m[2]}/${m[1]}` : '—';
}

function differs(p: DuplicatePair, field: keyof DuplicateSide): boolean {
    return p.a[field] !== null && p.b[field] !== null && p.a[field] !== p.b[field];
}

const rows: { field: keyof DuplicateSide; label: string; fmt?: (v: string | null) => string }[] = [
    { field: 'tipo_label', label: 'Tipo' },
    { field: 'status_label', label: 'Situação' },
    { field: 'numero_edital', label: 'Edital' },
    { field: 'inscricao_inicio', label: 'Inscrições de', fmt: date },
    { field: 'inscricao_fim', label: 'Inscrições até', fmt: date },
    { field: 'data_prova', label: 'Prova', fmt: date },
    { field: 'vagas_total', label: 'Vagas' },
    { field: 'fontes', label: 'Fontes' },
];

function show(side: DuplicateSide, row: (typeof rows)[number]): string {
    const value = side[row.field];
    if (row.fmt) return row.fmt(value as string | null);
    return value === null || value === '' ? '—' : String(value);
}
</script>

<template>
    <AppLayout title="Duplicados">
        <p class="mb-4 text-sm text-surface-500">
            Concursos em andamento do mesmo órgão com o mesmo edital, a mesma data de prova, o mesmo fim de inscrições
            ou metade dos cargos em comum. Juntar move fontes, cargos, documentos e acompanhamento para o que fica e
            apaga o outro.
        </p>

        <Message v-if="pairs.length === 0" severity="success" :closable="false">
            Nenhum par suspeito no momento.
        </Message>

        <ul class="flex flex-col gap-4">
            <li v-for="p in pairs" :key="p.key" class="card flex flex-col gap-3 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ p.orgao }}</span>
                    <div class="flex flex-wrap gap-1">
                        <Tag v-for="s in p.sinais" :key="s.code" :value="s.label" severity="warn" />
                        <Tag
                            v-if="p.cargos_em_comum > 0"
                            :value="`${p.cargos_em_comum} cargo(s) em comum`"
                            severity="secondary"
                        />
                        <Tag v-if="!p.mesmo_tipo" value="Tipos diferentes" severity="info" />
                    </div>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    <div
                        v-for="side in [p.a, p.b]"
                        :key="side.id"
                        class="flex flex-col gap-2 rounded-lg border p-3"
                        :class="
                            choiceOf(p).keep === side.id
                                ? 'border-primary'
                                : 'border-surface-200 dark:border-surface-700'
                        "
                    >
                        <div class="flex items-start justify-between gap-2">
                            <Link
                                :href="route('concursos.show', side.id)"
                                class="text-sm font-medium hover:underline"
                                target="_blank"
                            >
                                #{{ side.id }} {{ side.titulo }}
                            </Link>
                            <label class="flex shrink-0 items-center gap-1 text-xs">
                                <input
                                    v-model="choiceOf(p).keep"
                                    type="radio"
                                    :name="`keep-${p.key}`"
                                    :value="side.id"
                                />
                                Fica
                            </label>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                            <template v-for="row in rows" :key="row.field">
                                <dt class="text-surface-500">{{ row.label }}</dt>
                                <dd
                                    :class="{
                                        'font-semibold text-amber-600 dark:text-amber-400': differs(p, row.field),
                                    }"
                                >
                                    {{ show(side, row) }}
                                </dd>
                            </template>
                        </dl>
                        <p class="text-xs text-surface-500">
                            {{ side.cargos_total }} cargo(s): {{ side.cargos.join('; ')
                            }}<span v-if="side.cargos_total > side.cargos.length">…</span>
                        </p>
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center justify-end gap-2 border-t border-surface-100 pt-3 dark:border-surface-800"
                >
                    <template v-if="confirming === p.key">
                        <span class="text-sm">
                            Juntar o #{{ absorbOf(p) }} no #{{ choiceOf(p).keep }}? O #{{ absorbOf(p) }} é apagado.
                        </span>
                        <Button label="Cancelar" text size="small" @click="confirming = null" />
                        <Button
                            label="Juntar"
                            icon="pi pi-check"
                            severity="danger"
                            size="small"
                            :loading="busy === p.key"
                            @click="merge(p)"
                        />
                    </template>
                    <template v-else>
                        <Select
                            v-model="choiceOf(p).tipo"
                            :options="tipos"
                            option-label="label"
                            option-value="value"
                            placeholder="Tipo certo"
                            size="small"
                        />
                        <Button
                            label="Não são o mesmo"
                            icon="pi pi-times"
                            text
                            size="small"
                            :loading="busy === p.key"
                            @click="dismiss(p)"
                        />
                        <Button
                            label="Juntar"
                            icon="pi pi-clone"
                            size="small"
                            :disabled="!choiceOf(p).tipo"
                            @click="confirming = p.key"
                        />
                    </template>
                </div>
            </li>
        </ul>
    </AppLayout>
</template>
