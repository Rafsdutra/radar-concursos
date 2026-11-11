<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';

import FieldError from '@/Components/FieldError.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

defineProps<{ status?: string | null }>();

const form = useForm({ email: '' });
</script>

<template>
    <GuestLayout title="Recuperar senha" subtitle="Enviaremos um link de redefinição para o seu e-mail">
        <Message v-if="status" severity="success" class="mb-4">{{ status }}</Message>
        <form class="flex flex-col gap-4" @submit.prevent="form.post('/forgot-password')">
            <div>
                <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
                <InputText
                    id="email"
                    v-model="form.email"
                    type="email"
                    autofocus
                    fluid
                    :invalid="!!form.errors.email"
                />
                <FieldError :message="form.errors.email" />
            </div>
            <Button type="submit" label="Enviar link" :loading="form.processing" fluid />
        </form>
        <template #footer>
            <Link href="/login" class="text-primary hover:underline">Voltar para o login</Link>
        </template>
    </GuestLayout>
</template>
