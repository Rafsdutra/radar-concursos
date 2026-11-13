<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Tag from 'primevue/tag';

import ConcursoStatusTag from '@/Components/ConcursoStatusTag.vue';
import FavoriteButton from '@/Components/FavoriteButton.vue';
import { date, money, prazoLabel, prazoSeverity } from '@/lib/money';
import type { ConcursoCard } from '@/types/concursos';

defineProps<{ concurso: ConcursoCard }>();
</script>

<template>
    <article class="card card-hover relative flex flex-col gap-3 overflow-hidden p-4">
        <!-- Área prioritária (TI / Téc. Enfermagem): faixa com o degradê da marca -->
        <span
            v-if="concurso.has_ti || concurso.has_tec_enfermagem"
            class="bg-brand absolute inset-y-0 left-0 w-1"
            aria-hidden="true"
        />
        <div class="flex items-start gap-2">
            <div class="min-w-0 flex-1">
                <Link
                    :href="route('concursos.show', concurso.id)"
                    class="line-clamp-2 font-display font-semibold after:absolute after:inset-0 hover:text-primary"
                >
                    {{ concurso.orgao }}
                </Link>
                <p class="mt-0.5 text-xs text-surface-500">
                    <span v-if="concurso.municipio">{{ concurso.municipio }} · </span>
                    {{ concurso.uf ?? 'Nacional' }} · {{ concurso.esfera_label }}
                    <span v-if="concurso.banca"> · {{ concurso.banca.sigla ?? concurso.banca.nome }}</span>
                    <span v-if="concurso.tipo === 'processo_seletivo'"> · Processo seletivo</span>
                </p>
            </div>
            <!-- Fica acima do link "esticado" do card -->
            <div class="relative z-10">
                <FavoriteButton :concurso-id="concurso.id" :favorito="concurso.tracking?.favorito ?? false" />
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <ConcursoStatusTag :status="concurso.status" :label="concurso.status_label" />
            <Tag v-if="concurso.has_ti" value="TI" severity="info" icon="pi pi-desktop" />
            <Tag v-if="concurso.has_tec_enfermagem" value="Téc. Enfermagem" severity="info" icon="pi pi-heart" />
            <Tag
                v-if="concurso.dias_restantes !== null && concurso.dias_restantes >= 0"
                :value="`Inscrições: ${prazoLabel(concurso.dias_restantes)}`"
                :severity="prazoSeverity(concurso.dias_restantes)"
            />
            <Tag
                v-if="concurso.tracking?.status_pessoal"
                :value="concurso.tracking.status_pessoal"
                severity="secondary"
                class="capitalize"
            />
        </div>

        <ul v-if="concurso.cargos_destaque.length" class="flex flex-col gap-0.5 text-sm">
            <li v-for="c in concurso.cargos_destaque" :key="c.nome" class="flex items-center gap-1.5">
                <i
                    :class="
                        c.filtro === 'match'
                            ? 'pi pi-check-circle text-green-600'
                            : 'pi pi-question-circle text-amber-500'
                    "
                    class="text-xs"
                    :title="c.filtro === 'match' ? 'Passa no filtro' : 'Salário ou formação a confirmar'"
                />
                <span class="truncate">{{ c.nome }}</span>
                <span v-if="c.is_ti" class="text-xs font-medium text-primary">TI</span>
                <span v-if="c.is_tec_enfermagem" class="text-xs font-medium text-primary">Téc. Enf.</span>
            </li>
            <li
                v-if="concurso.cargos_destaque_total > concurso.cargos_destaque.length"
                class="text-xs text-surface-500"
            >
                + {{ concurso.cargos_destaque_total - concurso.cargos_destaque.length }} cargo(s) compatível(is)
            </li>
        </ul>

        <div
            class="mt-auto flex items-end justify-between gap-3 border-t border-surface-100 pt-3 dark:border-surface-800"
        >
            <dl class="flex gap-4 text-xs">
                <div>
                    <dt class="text-surface-500">Vagas</dt>
                    <dd class="font-semibold tabular-nums">{{ concurso.vagas_total ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-surface-500">Inscrições até</dt>
                    <dd class="font-semibold tabular-nums">{{ date(concurso.inscricao_fim) }}</dd>
                </div>
            </dl>
            <p class="text-right leading-tight">
                <span v-if="concurso.salario_max != null" class="block text-[11px] text-surface-500">até</span>
                <span
                    v-if="concurso.salario_max != null"
                    class="font-display text-lg font-bold text-primary tabular-nums"
                >
                    {{ money(concurso.salario_max, true) }}
                </span>
                <span v-else class="text-xs text-surface-500">Salário a confirmar</span>
            </p>
        </div>
    </article>
</template>
