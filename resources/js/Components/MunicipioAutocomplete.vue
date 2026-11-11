<script setup lang="ts">
import AutoComplete, { type AutoCompleteCompleteEvent } from 'primevue/autocomplete';
import { ref } from 'vue';

import type { MunicipioOption } from '@/types/concursos';

const props = withDefaults(
    defineProps<{ ufs?: string[]; multiple?: boolean; placeholder?: string; inputId?: string }>(),
    {
        ufs: () => [],
        multiple: false,
        placeholder: 'Digite o município',
    },
);

const model = defineModel<MunicipioOption | MunicipioOption[] | null>({ default: null });
const suggestions = ref<MunicipioOption[]>([]);
let controller: AbortController | null = null;

async function search(event: AutoCompleteCompleteEvent): Promise<void> {
    controller?.abort();
    controller = new AbortController();
    const params = new URLSearchParams({ q: event.query });
    props.ufs.forEach((uf) => params.append('uf[]', uf));
    try {
        const res = await fetch(`${route('municipios.search')}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        suggestions.value = res.ok ? ((await res.json()) as MunicipioOption[]) : [];
    } catch {
        // requisição cancelada por uma digitação mais nova
    }
}
</script>

<template>
    <AutoComplete
        v-model="model"
        :suggestions="suggestions"
        :option-label="(m: MunicipioOption) => `${m.nome} - ${m.uf}`"
        :multiple="multiple"
        :min-length="2"
        :delay="250"
        :placeholder="placeholder"
        :input-id="inputId"
        force-selection
        fluid
        @complete="search"
    />
</template>
