<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';

import FieldError from '@/Components/FieldError.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });

function submit(): void {
    form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <GuestLayout title="Criar conta">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <div>
                <label for="name" class="mb-1 block text-sm font-medium">Nome</label>
                <InputText
                    id="name"
                    v-model="form.name"
                    autocomplete="name"
                    autofocus
                    fluid
                    :invalid="!!form.errors.name"
                />
                <FieldError :message="form.errors.name" />
            </div>
            <div>
                <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
                <InputText
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    fluid
                    :invalid="!!form.errors.email"
                />
                <FieldError :message="form.errors.email" />
            </div>
            <div>
                <label for="password" class="mb-1 block text-sm font-medium">Senha</label>
                <Password
                    v-model="form.password"
                    input-id="password"
                    toggle-mask
                    fluid
                    autocomplete="new-password"
                    :invalid="!!form.errors.password"
                />
                <FieldError :message="form.errors.password" />
            </div>
            <div>
                <label for="password_confirmation" class="mb-1 block text-sm font-medium">Confirmar senha</label>
                <Password
                    v-model="form.password_confirmation"
                    input-id="password_confirmation"
                    :feedback="false"
                    toggle-mask
                    fluid
                    autocomplete="new-password"
                />
            </div>
            <Button type="submit" label="Criar conta" :loading="form.processing" fluid />
        </form>

        <template #footer>
            Já tem conta?
            <Link href="/login" class="text-primary hover:underline">Entrar</Link>
        </template>
    </GuestLayout>
</template>
