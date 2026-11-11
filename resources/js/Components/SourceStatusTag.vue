<script setup lang="ts">
import Tag from 'primevue/tag';
import { computed } from 'vue';

import type { SourceRow } from '@/types/sources';

const props = defineProps<{ source: SourceRow }>();

const state = computed(() => {
    const s = props.source;
    if (!s.ativa) return { label: 'Inativa', severity: 'secondary' };
    if (!s.healthy) return { label: 'Com problema', severity: 'danger' };
    if (!s.last_run_at) return { label: 'Aguardando 1ª coleta', severity: 'info' };
    return { label: 'Saudável', severity: 'success' };
});
</script>

<template>
    <Tag :value="state.label" :severity="state.severity" />
</template>
