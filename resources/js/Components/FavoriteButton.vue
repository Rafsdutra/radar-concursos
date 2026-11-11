<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import { ref, watch } from 'vue';

const props = defineProps<{ concursoId: number; favorito: boolean; size?: 'small' | 'large' }>();

// Atualização otimista: o ícone muda na hora; volta se a requisição falhar.
const local = ref(props.favorito);
watch(
    () => props.favorito,
    (v) => (local.value = v),
);

function toggle(): void {
    const next = !local.value;
    local.value = next;
    router.patch(
        route('concursos.tracking', props.concursoId),
        { favorito: next },
        {
            preserveScroll: true,
            preserveState: true,
            onError: () => (local.value = !next),
        },
    );
}
</script>

<template>
    <Button
        :icon="local ? 'pi pi-star-fill' : 'pi pi-star'"
        :severity="local ? 'warn' : 'secondary'"
        text
        rounded
        :size="size"
        :aria-label="local ? 'Remover dos favoritos' : 'Favoritar'"
        :aria-pressed="local"
        @click.stop.prevent="toggle"
    />
</template>
