<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Message from 'primevue/message';
import SelectButton from 'primevue/selectbutton';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { computed, ref } from 'vue';

import ConcursoStatusTag from '@/Components/ConcursoStatusTag.vue';
import FavoriteButton from '@/Components/FavoriteButton.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import { cargoSalary, date, money, prazoLabel, prazoSeverity } from '@/lib/money';
import type { ConcursoDetail, Option, StatusPessoal } from '@/types/concursos';

const props = defineProps<{
    concurso: ConcursoDetail;
    profile: { id: number; nome: string } | null;
    statusPessoalOptions: Option<StatusPessoal>[];
}>();

const c = computed(() => props.concurso);
const statusPessoal = ref<StatusPessoal | null>(props.concurso.tracking?.status_pessoal ?? null);
const notes = useForm({ anotacoes: props.concurso.tracking?.anotacoes ?? '' });
const showAllCargos = ref(false);

const compativeis = computed(() => c.value.cargos.filter((x) => x.filtro !== 'no_match'));
const outros = computed(() => c.value.cargos.filter((x) => x.filtro === 'no_match'));

const reviewLabels: Record<string, string> = {
    salario_desconhecido: 'salário do cargo não identificado',
    formacao_desconhecida: 'formação exigida não identificada',
    escolaridade_desconhecida: 'escolaridade não identificada',
    cargos_nao_identificados: 'cargos não listados pela fonte',
    baixa_confianca: 'dados extraídos com baixa confiança',
};

function setStatus(value: StatusPessoal | null): void {
    statusPessoal.value = value;
    router.patch(route('concursos.tracking', c.value.id), { status_pessoal: value }, { preserveScroll: true });
}

function saveNotes(): void {
    notes.patch(route('concursos.tracking', c.value.id), { preserveScroll: true });
}

function eventDetail(e: ConcursoDetail['events'][number]): string | null {
    const p = e.payload as Record<string, any>; // eslint-disable-line @typescript-eslint/no-explicit-any
    switch (e.type) {
        case 'datas_inscricao_alteradas':
            return `${date(p.de?.fim)} → ${date(p.para?.fim)}`;
        case 'data_prova_alterada':
            return `${date(p.de)} → ${date(p.para)}`;
        case 'vagas_alteradas':
            return `${p.de ?? '—'} → ${p.para ?? '—'} vagas`;
        case 'status_alterado':
            return `${String(p.de).replaceAll('_', ' ')} → ${String(p.para).replaceAll('_', ' ')}`;
        default:
            return null;
    }
}
</script>

<template>
    <AppLayout :title="c.orgao">
        <Link :href="route('concursos.index')" class="mb-3 inline-flex items-center gap-1 text-sm text-primary">
            <i class="pi pi-arrow-left text-xs" /> Concursos
        </Link>

        <div class="grid gap-4 lg:grid-cols-[1fr_20rem]">
            <div class="flex min-w-0 flex-col gap-4">
                <!-- Cabeçalho -->
                <section
                    class="rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
                >
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <h2 class="text-lg font-semibold">{{ c.orgao }}</h2>
                            <p class="text-sm text-surface-500">
                                <span v-if="c.municipio">{{ c.municipio }} · </span>{{ c.uf ?? 'Nacional' }} ·
                                {{ c.esfera_label }} · {{ c.poder }}
                                <span v-if="c.tipo === 'processo_seletivo'"> · Processo seletivo</span>
                            </p>
                        </div>
                        <a
                            :href="route('concursos.ics', c.id)"
                            class="p-button p-button-text p-button-rounded p-button-secondary p-button-icon-only"
                            title="Adicionar à agenda (.ics)"
                            aria-label="Adicionar à agenda"
                        >
                            <i class="pi pi-calendar-plus" />
                        </a>
                        <FavoriteButton :concurso-id="c.id" :favorito="c.tracking?.favorito ?? false" size="large" />
                    </div>
                    <p class="mt-2 text-sm">{{ c.titulo }}</p>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <ConcursoStatusTag :status="c.status" :label="c.status_label" />
                        <Tag v-if="c.has_ti" value="Tem cargo de TI" severity="info" icon="pi pi-desktop" />
                        <Tag
                            v-if="c.has_tec_enfermagem"
                            value="Tem cargo de Técnico em Enfermagem"
                            severity="info"
                            icon="pi pi-heart"
                        />
                        <Tag
                            v-if="c.dias_restantes !== null && c.dias_restantes >= 0"
                            :value="`Inscrições: ${prazoLabel(c.dias_restantes)}`"
                            :severity="prazoSeverity(c.dias_restantes)"
                        />
                        <Tag v-if="c.numero_edital" :value="`Edital ${c.numero_edital}`" severity="secondary" />
                    </div>
                    <p v-if="c.resumo" class="mt-3 text-sm text-surface-600 dark:text-surface-300">{{ c.resumo }}</p>
                </section>

                <Message v-if="c.needs_review" severity="warn" :closable="false">
                    Dados incompletos: {{ c.review_reasons.map((r) => reviewLabels[r] ?? r).join(', ') }}. Confira o
                    edital antes de se inscrever.
                </Message>

                <!-- Cargos -->
                <section
                    class="rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
                >
                    <h3 class="mb-1 font-semibold">Cargos</h3>
                    <p class="mb-3 text-xs text-surface-500">
                        {{ compativeis.length }} de {{ c.cargos.length }} compatível(is) com o perfil
                        <strong>{{ profile?.nome ?? 'padrão' }}</strong>
                    </p>
                    <ul class="flex flex-col divide-y divide-surface-100 dark:divide-surface-800">
                        <li
                            v-for="cargo in showAllCargos ? [...compativeis, ...outros] : compativeis"
                            :key="cargo.id"
                            class="flex flex-col gap-1 py-2 sm:flex-row sm:items-center sm:gap-3"
                            :class="{ 'opacity-60': cargo.filtro === 'no_match' }"
                        >
                            <div class="flex min-w-0 flex-1 items-start gap-2">
                                <i
                                    class="mt-1 text-xs"
                                    :class="{
                                        'pi pi-check-circle text-green-600': cargo.filtro === 'match',
                                        'pi pi-question-circle text-amber-500': cargo.filtro === 'a_confirmar',
                                        'pi pi-minus-circle text-surface-400': cargo.filtro === 'no_match',
                                    }"
                                />
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ cargo.nome }}
                                        <span v-if="cargo.is_ti" class="ml-1 text-xs font-semibold text-primary"
                                            >TI</span
                                        >
                                        <span
                                            v-if="cargo.is_tec_enfermagem"
                                            class="ml-1 text-xs font-semibold text-primary"
                                            >Téc. Enfermagem</span
                                        >
                                    </p>
                                    <p class="text-xs text-surface-500">
                                        {{ cargo.escolaridade_label ?? 'Escolaridade não informada' }} ·
                                        {{ cargo.formacao_label }}
                                        <span v-if="cargo.vagas"> · {{ cargo.vagas }} vaga(s)</span>
                                        <span v-if="cargo.cadastro_reserva"> · cadastro reserva</span>
                                        <span v-if="cargo.jornada"> · {{ cargo.jornada }}</span>
                                    </p>
                                </div>
                            </div>
                            <span class="pl-5 text-sm sm:pl-0 sm:text-right">{{ cargoSalary(cargo) }}</span>
                        </li>
                        <li v-if="!compativeis.length" class="py-2 text-sm text-surface-500">
                            Nenhum cargo compatível com o perfil.
                        </li>
                    </ul>
                    <Button
                        v-if="outros.length"
                        :label="showAllCargos ? 'Ocultar os demais cargos' : `Ver os outros ${outros.length} cargo(s)`"
                        text
                        size="small"
                        class="mt-2"
                        @click="showAllCargos = !showAllCargos"
                    />
                </section>

                <!-- Linha do tempo -->
                <section
                    class="rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
                >
                    <h3 class="mb-3 font-semibold">Linha do tempo</h3>
                    <ol class="relative flex flex-col gap-3 border-l border-surface-200 pl-4 dark:border-surface-700">
                        <li v-for="e in c.events" :key="e.id" class="relative">
                            <span
                                class="absolute top-1.5 -left-[1.3rem] size-2.5 rounded-full bg-primary"
                                aria-hidden="true"
                            />
                            <p class="text-sm font-medium">{{ e.label }}</p>
                            <p v-if="eventDetail(e)" class="text-sm">{{ eventDetail(e) }}</p>
                            <p class="text-xs text-surface-500">
                                {{ formatDateTime(e.occurred_at) }}<span v-if="e.fonte"> · {{ e.fonte }}</span>
                            </p>
                        </li>
                    </ol>
                </section>
            </div>

            <!-- Lateral -->
            <div class="flex flex-col gap-4">
                <section
                    class="rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
                >
                    <h3 class="mb-3 font-semibold">Datas e valores</h3>
                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                        <dt class="text-surface-500">Inscrições</dt>
                        <dd>
                            <template v-if="c.inscricao_inicio">{{ date(c.inscricao_inicio) }} a </template>
                            {{ date(c.inscricao_fim) }}
                        </dd>
                        <dt class="text-surface-500">Prova</dt>
                        <dd>{{ date(c.data_prova) }}</dd>
                        <dt class="text-surface-500">Taxa</dt>
                        <dd>
                            <template v-if="c.taxa_min && c.taxa_max && c.taxa_min !== c.taxa_max">
                                {{ money(c.taxa_min) }} a {{ money(c.taxa_max) }}
                            </template>
                            <template v-else>{{ money(c.taxa_min ?? c.taxa_max) }}</template>
                        </dd>
                        <dt class="text-surface-500">Remuneração</dt>
                        <dd>
                            <template
                                v-if="
                                    c.salario_faixa_min &&
                                    c.salario_faixa_max &&
                                    c.salario_faixa_min !== c.salario_faixa_max
                                "
                            >
                                {{ money(c.salario_faixa_min, true) }} a {{ money(c.salario_faixa_max, true) }}
                            </template>
                            <template v-else>até {{ money(c.salario_max, true) }}</template>
                        </dd>
                        <dt class="text-surface-500">Vagas</dt>
                        <dd>{{ c.vagas_total ?? '—' }}</dd>
                        <dt class="text-surface-500">Banca</dt>
                        <dd>{{ c.banca?.nome ?? 'não identificada' }}</dd>
                    </dl>
                    <div class="mt-4 flex flex-col gap-2">
                        <Button
                            v-if="c.url_edital"
                            as="a"
                            :href="c.url_edital"
                            target="_blank"
                            rel="noopener"
                            label="Abrir edital"
                            icon="pi pi-file-pdf"
                            fluid
                        />
                        <Button
                            v-if="c.url_inscricao"
                            as="a"
                            :href="c.url_inscricao"
                            target="_blank"
                            rel="noopener"
                            label="Página de inscrição"
                            icon="pi pi-external-link"
                            severity="secondary"
                            outlined
                            fluid
                        />
                    </div>
                </section>

                <section
                    class="rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
                >
                    <h3 class="mb-3 font-semibold">Meu acompanhamento</h3>
                    <SelectButton
                        :model-value="statusPessoal"
                        :options="statusPessoalOptions"
                        option-label="label"
                        option-value="value"
                        aria-label="Status pessoal"
                        class="mb-3 flex w-full [&>*]:flex-1"
                        @update:model-value="setStatus"
                    />
                    <label for="anotacoes" class="mb-1 block text-sm font-medium">Anotações</label>
                    <Textarea id="anotacoes" v-model="notes.anotacoes" rows="4" auto-resize fluid maxlength="5000" />
                    <div class="mt-2 flex items-center gap-2">
                        <Button
                            label="Salvar anotações"
                            size="small"
                            :loading="notes.processing"
                            :disabled="!notes.isDirty"
                            @click="saveNotes"
                        />
                        <span v-if="notes.recentlySuccessful" class="text-xs text-surface-500">Salvo.</span>
                    </div>
                </section>

                <section
                    class="rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
                >
                    <h3 class="mb-3 font-semibold">Documentos e fontes</h3>
                    <ul class="flex flex-col gap-2 text-sm">
                        <li v-for="d in c.documents" :key="d.id">
                            <a :href="d.url" target="_blank" rel="noopener" class="text-primary hover:underline">
                                <i class="pi pi-file mr-1 text-xs" />{{ d.titulo ?? d.tipo_label }}
                            </a>
                        </li>
                        <li v-for="s in c.sources" :key="s.url">
                            <a :href="s.url" target="_blank" rel="noopener" class="text-primary hover:underline">
                                <i class="pi pi-link mr-1 text-xs" />{{ s.nome }}
                            </a>
                            <span class="block text-xs text-surface-500"
                                >visto por último {{ formatDateTime(s.last_seen_at) }}</span
                            >
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
