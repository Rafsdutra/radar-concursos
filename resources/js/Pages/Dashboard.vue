<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

import ConcursoCard from '@/Components/ConcursoCard.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { ConcursoCard as Card } from '@/types/concursos';

const props = defineProps<{
    profile: { id: number; nome: string } | null;
    stats: {
        novos_24h: number;
        novos_7d: number;
        inscricoes_abertas: number;
        prazos_semana: number;
        a_confirmar: number;
        favoritos: number;
    };
    prazos: Card[];
    favoritos: Card[];
    porUf: { uf: string; total: number }[];
}>();

const cards = computed(() => [
    {
        label: 'Novos (24 h)',
        value: props.stats.novos_24h,
        icon: 'pi pi-sparkles',
        href: route('concursos.index', { ordem: 'recentes' }),
    },
    {
        label: 'Novos (7 dias)',
        value: props.stats.novos_7d,
        icon: 'pi pi-calendar-plus',
        href: route('concursos.index', { ordem: 'recentes' }),
    },
    {
        label: 'Inscrições abertas',
        value: props.stats.inscricoes_abertas,
        icon: 'pi pi-pencil',
        href: route('concursos.index', { status: ['inscricoes_abertas'] }),
    },
    {
        label: 'Prazos da semana',
        value: props.stats.prazos_semana,
        icon: 'pi pi-clock',
        href: route('concursos.index', { prazo: 7, ordem: 'prazo' }),
    },
    {
        label: 'A confirmar',
        value: props.stats.a_confirmar,
        icon: 'pi pi-question-circle',
        href: route('concursos.index', { tab: 'desconhecido' }),
    },
    {
        label: 'Favoritos',
        value: props.stats.favoritos,
        icon: 'pi pi-star',
        href: route('concursos.index', { favoritos: 1, tab: 'todos' }),
    },
]);

const maxUf = computed(() => Math.max(1, ...props.porUf.map((u) => u.total)));
</script>

<template>
    <AppLayout title="Início">
        <p v-if="profile" class="mb-3 text-sm text-surface-500">
            Números do perfil <strong class="text-surface-700 dark:text-surface-200">{{ profile.nome }}</strong> ·
            <Link :href="route('filter-profiles.index')" class="text-primary hover:underline">editar perfis</Link>
        </p>

        <section class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            <Link
                v-for="c in cards"
                :key="c.label"
                :href="c.href"
                class="rounded-xl border border-surface-200 bg-surface-0 p-4 transition-shadow hover:shadow-md dark:border-surface-800 dark:bg-surface-900"
            >
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs text-surface-500 dark:text-surface-400">{{ c.label }}</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">{{ c.value }}</p>
                    </div>
                    <i :class="c.icon" class="text-primary" />
                </div>
            </Link>
        </section>

        <div class="mt-6 grid gap-6 xl:grid-cols-[1fr_22rem]">
            <div class="flex flex-col gap-6">
                <section>
                    <div class="mb-2 flex items-center justify-between">
                        <h2 class="font-semibold">Inscrições terminando nos próximos 7 dias</h2>
                        <Link
                            :href="route('concursos.index', { prazo: 7, ordem: 'prazo' })"
                            class="text-sm text-primary"
                            >ver todos</Link
                        >
                    </div>
                    <div v-if="prazos.length" class="grid gap-3 md:grid-cols-2">
                        <ConcursoCard v-for="c in prazos" :key="c.id" :concurso="c" />
                    </div>
                    <p v-else class="text-sm text-surface-500">Nenhum prazo compatível terminando esta semana.</p>
                </section>

                <section>
                    <div class="mb-2 flex items-center justify-between">
                        <h2 class="font-semibold">Favoritos</h2>
                        <Link
                            :href="route('concursos.index', { favoritos: 1, tab: 'todos' })"
                            class="text-sm text-primary"
                        >
                            ver todos
                        </Link>
                    </div>
                    <div v-if="favoritos.length" class="grid gap-3 md:grid-cols-2">
                        <ConcursoCard v-for="c in favoritos" :key="c.id" :concurso="c" />
                    </div>
                    <p v-else class="text-sm text-surface-500">
                        Toque na <i class="pi pi-star text-xs" /> de um concurso para acompanhá-lo aqui.
                    </p>
                </section>
            </div>

            <section
                class="h-fit rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
            >
                <h2 class="mb-3 font-semibold">Compatíveis por UF</h2>
                <ul class="flex flex-col gap-3">
                    <li v-for="u in porUf" :key="u.uf">
                        <Link
                            :href="
                                u.uf === 'BR'
                                    ? route('concursos.index', { esfera: ['federal'] })
                                    : route('concursos.index', { uf: [u.uf] })
                            "
                            class="flex items-center gap-3 text-sm hover:underline"
                        >
                            <span class="w-16 font-medium">{{ u.uf === 'BR' ? 'Nacional' : u.uf }}</span>
                            <span class="h-2 flex-1 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800">
                                <span
                                    class="block h-full rounded-full bg-primary"
                                    :style="{ width: `${(u.total / maxUf) * 100}%` }"
                                />
                            </span>
                            <span class="w-8 text-right tabular-nums">{{ u.total }}</span>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
