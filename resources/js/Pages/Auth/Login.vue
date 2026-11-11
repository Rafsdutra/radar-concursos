<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Password from 'primevue/password';

import FieldError from '@/Components/FieldError.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

defineProps<{ canResetPassword: boolean; canRegister: boolean; status?: string | null }>();

const form = useForm({ email: '', password: '', remember: false });

function submit(): void {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <GuestLayout title="Entrar" subtitle="Acompanhe concursos do Sul e do Maranhão">
        <Message v-if="status" severity="success" class="mb-4">{{ status }}</Message>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <div>
                <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
                <InputText
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    autofocus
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
                    :feedback="false"
                    toggle-mask
                    fluid
                    autocomplete="current-password"
                    :invalid="!!form.errors.password"
                />
                <FieldError :message="form.errors.password" />
            </div>
            <div class="flex items-center justify-between text-sm">
                <label class="flex items-center gap-2">
                    <Checkbox v-model="form.remember" binary input-id="remember" />
                    Lembrar de mim
                </label>
                <Link v-if="canResetPassword" href="/forgot-password" class="text-primary hover:underline">
                    Esqueci a senha
                </Link>
            </div>
            <Button type="submit" label="Entrar" :loading="form.processing" fluid />
        </form>

        <template v-if="canRegister" #footer>
            Não tem conta?
            <Link href="/register" class="text-primary hover:underline">Cadastre-se</Link>
        </template>
    </GuestLayout>
</template>
