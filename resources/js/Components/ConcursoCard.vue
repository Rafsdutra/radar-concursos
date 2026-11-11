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
    <article
        class="relative flex flex-col gap-2 rounded-xl border border-surface-200 bg-surface-0 p-4 transition-shadow hover:shadow-md dark:border-surface-800 dark:bg-surface-900"
        :class="{ 'border-l-4 border-l-primary': concurso.has_ti || concurso.has_tec_enfermagem }"
    >
        <div class="flex items-start gap-2">
            <div class="min-w-0 flex-1">
                <Link
                    :href="route('concursos.show', concurso.id)"
                    class="line-clamp-2 font-medium after:absolute after:inset-0 hover:underline"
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

        <dl class="mt-auto grid grid-cols-3 gap-2 border-t border-surface-100 pt-2 text-xs dark:border-surface-800">
            <div>
                <dt class="text-surface-500">Salário até</dt>
                <dd class="font-medium">{{ money(concurso.salario_max, true) }}</dd>
            </div>
            <div>
                <dt class="text-surface-500">Vagas</dt>
                <dd class="font-medium">{{ concurso.vagas_total ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-surface-500">Inscrições até</dt>
                <dd class="font-medium">{{ date(concurso.inscricao_fim) }}</dd>
            </div>
        </dl>
    </article>
</template>
