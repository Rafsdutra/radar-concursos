<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Message from 'primevue/message';

import CriteriaForm from '@/Components/CriteriaForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { cloneProps } from '@/lib/clone';
import type { CriteriaForm as Criteria, CriteriaOptions, MunicipioOption } from '@/types/concursos';

const props = defineProps<{ criteria: Criteria; options: CriteriaOptions; municipios: MunicipioOption[] }>();

const form = useForm({ criteria: cloneProps(props.criteria) });

function save(): void {
    form.put(route('admin.criteria.update'), { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Critérios globais">
        <div class="mx-auto flex max-w-3xl flex-col gap-4">
            <Message severity="info" :closable="false">
                Estes critérios marcam os cargos de interesse no banco, alimentam a fila de revisão e servem de modelo
                para o perfil padrão de novos usuários. Ao salvar, todos os concursos são reclassificados em segundo
                plano.
            </Message>
            <form
                class="rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
                @submit.prevent="save"
            >
                <CriteriaForm
                    v-model="form.criteria"
                    :options="options"
                    :municipios="municipios"
                    :errors="form.errors"
                    id-prefix="gc"
                />
                <div class="mt-4 flex justify-end">
                    <Button
                        type="submit"
                        label="Salvar e reclassificar"
                        icon="pi pi-check"
                        :loading="form.processing"
                    />
                </div>
            </form>
        </div>
    </AppLayout>
</template>
