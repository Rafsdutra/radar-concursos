<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ status: string; label: string }>();

/**
 * Cores de status: verde = inscrições abertas, roxo = previsto (ainda não abriu),
 * âmbar = em andamento (inscrições fechadas, provas), cinza = encerrado, vermelho = suspenso/cancelado.
 */
const tone = computed(() => {
    switch (props.status) {
        case 'inscricoes_abertas':
            return 'bg-emerald-500/15 text-emerald-700 ring-emerald-500/30 dark:text-emerald-300';
        case 'previsto':
        case 'autorizado':
        case 'banca_definida':
        case 'edital_publicado':
            return 'bg-purple-500/15 text-purple-700 ring-purple-500/30 dark:text-purple-300';
        case 'inscricoes_encerradas':
        case 'provas_realizadas':
            return 'bg-amber-500/15 text-amber-700 ring-amber-500/30 dark:text-amber-300';
        case 'suspenso':
        case 'cancelado':
            return 'bg-red-500/15 text-red-700 ring-red-500/30 dark:text-red-300';
        default:
            return 'bg-surface-500/15 text-surface-600 ring-surface-500/25 dark:text-surface-300';
    }
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset"
        :class="tone"
    >
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        {{ label }}
    </span>
</template>
