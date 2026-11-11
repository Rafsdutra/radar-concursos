<script setup lang="ts">
import AutoComplete from 'primevue/autocomplete';
import InputNumber from 'primevue/inputnumber';
import MultiSelect from 'primevue/multiselect';
import Select from 'primevue/select';
import ToggleSwitch from 'primevue/toggleswitch';
import { computed, ref, watch } from 'vue';

import FieldError from '@/Components/FieldError.vue';
import MunicipioAutocomplete from '@/Components/MunicipioAutocomplete.vue';
import type { CriteriaForm, CriteriaOptions, MunicipioOption } from '@/types/concursos';

const props = defineProps<{
    options: CriteriaOptions;
    municipios?: MunicipioOption[];
    errors?: Record<string, string>;
    idPrefix: string;
}>();
const model = defineModel<CriteriaForm>({ required: true });

const ufOptions = computed(() => props.options.ufs.map((u) => ({ value: u.sigla, label: `${u.sigla} — ${u.nome}` })));
const selectedMunicipios = ref<MunicipioOption[]>(
    (props.municipios ?? []).filter((m) => model.value.municipios.includes(m.ibge_id)),
);
watch(selectedMunicipios, (list) => (model.value.municipios = list.map((m) => m.ibge_id)), { deep: true });

const err = (k: string) => props.errors?.[`criteria.${k}`];
const id = (name: string) => `${props.idPrefix}-${name}`;
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label :for="id('ufs')" class="mb-1 block text-sm font-medium">UFs</label>
            <MultiSelect
                v-model="model.ufs"
                :input-id="id('ufs')"
                :options="ufOptions"
                option-label="label"
                option-value="value"
                display="chip"
                filter
                fluid
                :invalid="!!err('ufs')"
            />
            <small class="text-xs text-surface-500"
                >Órgãos federais de abrangência nacional entram em qualquer UF.</small
            >
            <FieldError :message="err('ufs')" />
        </div>

        <div>
            <label :for="id('esc')" class="mb-1 block text-sm font-medium">Escolaridade</label>
            <MultiSelect
                v-model="model.escolaridades"
                :input-id="id('esc')"
                :options="options.escolaridades"
                option-label="label"
                option-value="value"
                fluid
                :invalid="!!err('escolaridades')"
            />
            <small class="text-xs text-surface-500">Técnico conta como médio.</small>
            <FieldError :message="err('escolaridades')" />
        </div>

        <div>
            <label :for="id('formacoes')" class="mb-1 block text-sm font-medium">Formação exigida aceita</label>
            <MultiSelect
                v-model="model.formacoes"
                :input-id="id('formacoes')"
                :options="options.formacoes"
                option-label="label"
                option-value="value"
                fluid
                :invalid="!!err('formacoes')"
            />
            <small class="text-xs text-surface-500">
                "Qualquer área" inclui nível médio sem curso específico. Marque "Formação específica" para aceitar
                todos.
            </small>
            <FieldError :message="err('formacoes')" />
        </div>

        <div class="sm:col-span-2">
            <label :for="id('excecoes')" class="mb-1 block text-sm font-medium">
                Aceitar mesmo exigindo formação específica
            </label>
            <AutoComplete
                v-model="model.formacoes_excecoes"
                :input-id="id('excecoes')"
                multiple
                :typeahead="false"
                placeholder="Nome do cargo e Enter (ex.: técnico em radiologia)"
                fluid
            />
            <FieldError :message="err('formacoes_excecoes')" />
        </div>

        <div>
            <label :for="id('esferas')" class="mb-1 block text-sm font-medium">Esferas</label>
            <MultiSelect
                v-model="model.esferas"
                :input-id="id('esferas')"
                :options="options.esferas"
                option-label="label"
                option-value="value"
                fluid
                :invalid="!!err('esferas')"
            />
            <FieldError :message="err('esferas')" />
        </div>

        <div>
            <label :for="id('salario')" class="mb-1 block text-sm font-medium">Remuneração mínima por cargo</label>
            <InputNumber
                v-model="model.salario_minimo"
                :input-id="id('salario')"
                mode="currency"
                currency="BRL"
                locale="pt-BR"
                :min="0"
                :step="500"
                fluid
                :invalid="!!err('salario_minimo')"
            />
            <FieldError :message="err('salario_minimo')" />
        </div>

        <div>
            <label :for="id('campo')" class="mb-1 block text-sm font-medium">Comparar com</label>
            <Select
                v-model="model.salario_campo"
                :input-id="id('campo')"
                :options="options.salario_campos"
                option-label="label"
                option-value="value"
                fluid
            />
        </div>

        <div>
            <label :for="id('faixa')" class="mb-1 block text-sm font-medium">Em faixas salariais, usar</label>
            <Select
                v-model="model.faixa_modo"
                :input-id="id('faixa')"
                :options="options.faixa_modos"
                option-label="label"
                option-value="value"
                fluid
            />
        </div>

        <div>
            <label :for="id('mun')" class="mb-1 block text-sm font-medium">Só estes municípios (opcional)</label>
            <MunicipioAutocomplete v-model="selectedMunicipios" :input-id="id('mun')" :ufs="model.ufs" multiple />
            <small class="text-xs text-surface-500">Vale só para órgãos municipais.</small>
        </div>

        <div class="sm:col-span-2">
            <label :for="id('kw')" class="mb-1 block text-sm font-medium">Palavras-chave no cargo (opcional)</label>
            <AutoComplete
                v-model="model.palavras_chave"
                :input-id="id('kw')"
                multiple
                :typeahead="false"
                placeholder="Digite e tecle Enter (ex.: analista, fiscal)"
                fluid
            />
        </div>

        <label class="flex items-center justify-between gap-3 text-sm">
            <span>
                <span class="font-medium">Mostrar itens a confirmar</span>
                <span class="block text-xs text-surface-500"
                    >Salário ou formação não identificados, em aba separada.</span
                >
            </span>
            <ToggleSwitch v-model="model.incluir_a_confirmar" />
        </label>

        <label class="flex items-center justify-between gap-3 text-sm">
            <span>
                <span class="font-medium">Somente TI e Técnico em Enfermagem</span>
                <span class="block text-xs text-surface-500">Desligado: essas áreas só ganham destaque.</span>
            </span>
            <ToggleSwitch v-model="model.apenas_prioritarios" />
        </label>
    </div>
</template>
