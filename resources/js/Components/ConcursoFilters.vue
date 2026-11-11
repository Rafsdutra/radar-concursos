<script setup lang="ts">
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import MultiSelect from 'primevue/multiselect';
import Select from 'primevue/select';
import ToggleSwitch from 'primevue/toggleswitch';
import { computed } from 'vue';

import MunicipioAutocomplete from '@/Components/MunicipioAutocomplete.vue';
import type { MunicipioOption, Option } from '@/types/concursos';

export interface ConcursoFilterValues {
    tab: 'padrao' | 'desconhecido' | 'todos';
    q?: string;
    uf?: string[];
    municipio?: number;
    esfera?: string[];
    escolaridade?: string[];
    salario_min?: number;
    status?: string[];
    prioritarios?: boolean;
    banca?: number;
    tipo?: string;
    prazo?: number;
    ordem?: string;
    perfil?: number;
    favoritos?: boolean;
}

export interface ConcursoFilterOptions {
    ufs: { sigla: string; nome: string; monitorada: boolean }[];
    esferas: Option[];
    escolaridades: Option[];
    status: Option[];
    bancas: { id: number; nome: string; sigla: string | null }[];
    profiles: { id: number; nome: string; is_default: boolean }[];
    municipio: MunicipioOption | null;
}

const props = defineProps<{ options: ConcursoFilterOptions; idPrefix: string }>();
const form = defineModel<ConcursoFilterValues>('form', { required: true });
const municipio = defineModel<MunicipioOption | null>('municipio', { default: null });
defineEmits<{ clear: [] }>();

const ufOptions = computed(() => props.options.ufs.map((u) => ({ value: u.sigla, label: `${u.sigla} — ${u.nome}` })));
const bancaOptions = computed(() =>
    props.options.bancas.map((b) => ({ value: b.id, label: b.sigla ? `${b.sigla} — ${b.nome}` : b.nome })),
);
const profileOptions = computed(() =>
    props.options.profiles.map((p) => ({ value: p.id, label: p.is_default ? `${p.nome} (padrão)` : p.nome })),
);

const prazos: Option<number>[] = [
    { value: 3, label: 'Terminam em 3 dias' },
    { value: 7, label: 'Terminam em 7 dias' },
    { value: 15, label: 'Terminam em 15 dias' },
    { value: 30, label: 'Terminam em 30 dias' },
];
const tipos: Option[] = [
    { value: 'concurso_publico', label: 'Concurso público' },
    { value: 'processo_seletivo', label: 'Processo seletivo' },
];

const id = (name: string) => `${props.idPrefix}-${name}`;
</script>

<template>
    <div class="flex flex-col gap-4">
        <div v-if="options.profiles.length > 1">
            <label :for="id('perfil')" class="mb-1 block text-sm font-medium">Perfil de filtro</label>
            <Select
                v-model="form.perfil"
                :input-id="id('perfil')"
                :options="profileOptions"
                option-label="label"
                option-value="value"
                placeholder="Perfil padrão"
                show-clear
                fluid
            />
        </div>

        <label class="flex items-center justify-between gap-2 text-sm font-medium">
            Só favoritos
            <ToggleSwitch v-model="form.favoritos" />
        </label>
        <label class="flex items-center justify-between gap-2 text-sm font-medium">
            Só TI e Téc. Enfermagem
            <ToggleSwitch v-model="form.prioritarios" />
        </label>

        <div>
            <label :for="id('uf')" class="mb-1 block text-sm font-medium">UF</label>
            <MultiSelect
                v-model="form.uf"
                :input-id="id('uf')"
                :options="ufOptions"
                option-label="label"
                option-value="value"
                placeholder="Todas do perfil"
                display="chip"
                filter
                fluid
            />
        </div>

        <div>
            <label :for="id('municipio')" class="mb-1 block text-sm font-medium">Município</label>
            <MunicipioAutocomplete v-model="municipio" :input-id="id('municipio')" :ufs="form.uf ?? []" />
        </div>

        <div>
            <label :for="id('escolaridade')" class="mb-1 block text-sm font-medium">Escolaridade</label>
            <MultiSelect
                v-model="form.escolaridade"
                :input-id="id('escolaridade')"
                :options="options.escolaridades"
                option-label="label"
                option-value="value"
                placeholder="Qualquer"
                fluid
            />
        </div>

        <div>
            <label :for="id('salario')" class="mb-1 block text-sm font-medium">Salário a partir de</label>
            <InputNumber
                v-model="form.salario_min"
                :input-id="id('salario')"
                mode="currency"
                currency="BRL"
                locale="pt-BR"
                :min="0"
                :step="500"
                :max-fraction-digits="0"
                placeholder="R$ 0"
                fluid
            />
        </div>

        <div>
            <label :for="id('prazo')" class="mb-1 block text-sm font-medium">Prazo de inscrição</label>
            <Select
                v-model="form.prazo"
                :input-id="id('prazo')"
                :options="prazos"
                option-label="label"
                option-value="value"
                placeholder="Qualquer"
                show-clear
                fluid
            />
        </div>

        <div>
            <label :for="id('status')" class="mb-1 block text-sm font-medium">Status</label>
            <MultiSelect
                v-model="form.status"
                :input-id="id('status')"
                :options="options.status"
                option-label="label"
                option-value="value"
                placeholder="Em andamento"
                fluid
            />
        </div>

        <div>
            <label :for="id('esfera')" class="mb-1 block text-sm font-medium">Esfera</label>
            <MultiSelect
                v-model="form.esfera"
                :input-id="id('esfera')"
                :options="options.esferas"
                option-label="label"
                option-value="value"
                placeholder="Todas"
                fluid
            />
        </div>

        <div>
            <label :for="id('tipo')" class="mb-1 block text-sm font-medium">Tipo</label>
            <Select
                v-model="form.tipo"
                :input-id="id('tipo')"
                :options="tipos"
                option-label="label"
                option-value="value"
                placeholder="Concursos e seletivos"
                show-clear
                fluid
            />
        </div>

        <div>
            <label :for="id('banca')" class="mb-1 block text-sm font-medium">Banca</label>
            <Select
                v-model="form.banca"
                :input-id="id('banca')"
                :options="bancaOptions"
                option-label="label"
                option-value="value"
                placeholder="Qualquer"
                filter
                show-clear
                fluid
            />
        </div>

        <Button label="Limpar filtros" icon="pi pi-filter-slash" text size="small" @click="$emit('clear')" />
    </div>
</template>
