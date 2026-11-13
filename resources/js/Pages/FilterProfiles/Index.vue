<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import { ref, watch } from 'vue';

import CriteriaForm from '@/Components/CriteriaForm.vue';
import FieldError from '@/Components/FieldError.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { cloneProps } from '@/lib/clone';
import { postJson } from '@/lib/http';
import { money } from '@/lib/money';
import type { CriteriaForm as Criteria, CriteriaOptions, MunicipioOption } from '@/types/concursos';

interface Profile {
    id: number;
    nome: string;
    is_default: boolean;
    notify: boolean;
    criteria: Criteria;
    counts: { padrao: number; desconhecido: number };
}

const props = defineProps<{
    profiles: Profile[];
    defaults: Criteria;
    options: CriteriaOptions;
    municipios: MunicipioOption[];
}>();

const dialog = ref(false);
const editing = ref<Profile | null>(null);
const form = useForm({ nome: '', notify: true, is_default: false, criteria: cloneProps(props.defaults) });
const preview = ref<{ padrao: number; desconhecido: number } | null>(null);
const previewLoading = ref(false);

function open(profile: Profile | null): void {
    editing.value = profile;
    form.clearErrors();
    form.defaults({
        nome: profile?.nome ?? '',
        notify: profile?.notify ?? true,
        is_default: profile?.is_default ?? false,
        criteria: cloneProps(profile?.criteria ?? props.defaults),
    });
    form.reset();
    preview.value = profile?.counts ?? null;
    dialog.value = true;
}

function save(): void {
    const opts = { preserveScroll: true, onSuccess: () => (dialog.value = false) };
    if (editing.value) form.put(route('filter-profiles.update', editing.value.id), opts);
    else form.post(route('filter-profiles.store'), opts);
}

function remove(profile: Profile): void {
    router.delete(route('filter-profiles.destroy', profile.id), { preserveScroll: true });
}

// Prévia ao vivo de quantos concursos casam com os critérios em edição
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | null = null;
watch(
    () => JSON.stringify(form.criteria),
    () => {
        if (!dialog.value) return;
        clearTimeout(timer);
        timer = setTimeout(async () => {
            controller?.abort();
            controller = new AbortController();
            previewLoading.value = true;
            try {
                preview.value = await postJson(
                    route('filter-profiles.preview'),
                    { criteria: form.criteria },
                    controller.signal,
                );
            } catch {
                // critérios incompletos (validação) ou requisição cancelada: mantém a última prévia
            } finally {
                previewLoading.value = false;
            }
        }, 500);
    },
);

function summary(c: Criteria): string {
    const parts = [c.ufs.join(', '), `a partir de ${money(c.salario_minimo * 100, true)}`];
    if (c.apenas_prioritarios) parts.push('só TI e téc. enfermagem');
    if (c.palavras_chave.length) parts.push(`"${c.palavras_chave.join('", "')}"`);
    return parts.join(' · ');
}
</script>

<template>
    <AppLayout title="Perfis de filtro">
        <template #actions>
            <Button label="Novo" icon="pi pi-plus" size="small" @click="open(null)" />
        </template>

        <p class="mb-4 max-w-2xl text-sm text-surface-500">
            Cada perfil define quais cargos interessam. O perfil padrão é usado na listagem e no início; os outros podem
            ser escolhidos nos filtros. Perfis com alerta ligado vão gerar notificações (em breve).
        </p>

        <ul class="grid gap-3 md:grid-cols-2">
            <li
                v-for="p in profiles"
                :key="p.id"
                class="flex flex-col gap-3 rounded-xl border border-surface-200 bg-surface-0 p-4 dark:border-surface-800 dark:bg-surface-900"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="font-medium">{{ p.nome }}</p>
                        <p class="text-xs text-surface-500">{{ summary(p.criteria) }}</p>
                    </div>
                    <div class="flex gap-1">
                        <Tag v-if="p.is_default" value="Padrão" severity="success" />
                        <Tag v-if="p.notify" value="Alerta" severity="info" icon="pi pi-bell" />
                    </div>
                </div>
                <div class="flex gap-4 text-sm">
                    <Link :href="route('concursos.index', { perfil: p.id })" class="hover:underline">
                        <strong>{{ p.counts.padrao }}</strong> compatíveis
                    </Link>
                    <Link
                        :href="route('concursos.index', { perfil: p.id, tab: 'desconhecido' })"
                        class="hover:underline"
                    >
                        <strong>{{ p.counts.desconhecido }}</strong> a confirmar
                    </Link>
                </div>
                <div class="mt-auto flex justify-end gap-1 border-t border-surface-100 pt-3 dark:border-surface-800">
                    <Button
                        v-if="profiles.length > 1"
                        label="Excluir"
                        icon="pi pi-trash"
                        severity="danger"
                        text
                        size="small"
                        @click="remove(p)"
                    />
                    <Button label="Editar" icon="pi pi-pencil" size="small" outlined @click="open(p)" />
                </div>
            </li>
        </ul>

        <Dialog
            v-model:visible="dialog"
            :header="editing ? 'Editar perfil' : 'Novo perfil'"
            modal
            :style="{ width: '44rem' }"
            :breakpoints="{ '768px': '96vw' }"
        >
            <form class="flex flex-col gap-4" @submit.prevent="save">
                <div>
                    <label for="pf-nome" class="mb-1 block text-sm font-medium">Nome</label>
                    <InputText id="pf-nome" v-model="form.nome" fluid :invalid="!!form.errors.nome" maxlength="80" />
                    <FieldError :message="form.errors.nome" />
                </div>
                <div class="flex flex-wrap gap-6 text-sm">
                    <label class="flex items-center gap-2"
                        ><ToggleSwitch v-model="form.is_default" /> Perfil padrão</label
                    >
                    <label class="flex items-center gap-2"
                        ><ToggleSwitch v-model="form.notify" /> Alertar novidades</label
                    >
                </div>

                <CriteriaForm
                    v-model="form.criteria"
                    :options="options"
                    :municipios="municipios"
                    :errors="form.errors"
                    id-prefix="pf"
                />

                <div
                    class="flex items-center gap-2 rounded-lg bg-surface-100 px-3 py-2 text-sm dark:bg-surface-800"
                    aria-live="polite"
                >
                    <i :class="previewLoading ? 'pi pi-spin pi-spinner' : 'pi pi-eye'" />
                    <span v-if="preview">
                        Hoje: <strong>{{ preview.padrao }}</strong> concurso(s) compatível(is) e
                        <strong>{{ preview.desconhecido }}</strong> a confirmar.
                    </span>
                    <span v-else>Ajuste os critérios para ver a prévia.</span>
                </div>
            </form>
            <template #footer>
                <Button label="Cancelar" severity="secondary" text @click="dialog = false" />
                <Button label="Salvar" icon="pi pi-check" :loading="form.processing" @click="save" />
            </template>
        </Dialog>
    </AppLayout>
</template>
