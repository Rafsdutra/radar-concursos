<script setup lang="ts">
import Tag from 'primevue/tag';
import { computed } from 'vue';

const props = defineProps<{ status: string; label: string }>();

const severity = computed(() => {
    switch (props.status) {
        case 'inscricoes_abertas':
            return 'success';
        case 'edital_publicado':
            return 'info';
        case 'previsto':
        case 'autorizado':
        case 'banca_definida':
            return 'contrast';
        case 'suspenso':
        case 'cancelado':
            return 'danger';
        default:
            return 'secondary';
    }
});
</script>

<template>
    <Tag :value="label" :severity="severity" />
</template>
