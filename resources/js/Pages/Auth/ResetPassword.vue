<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';

import FieldError from '@/Components/FieldError.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const props = defineProps<{ email: string; token: string }>();

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });

function submit(): void {
    form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <GuestLayout title="Nova senha">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <div>
                <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
                <InputText id="email" v-model="form.email" type="email" fluid :invalid="!!form.errors.email" />
                <FieldError :message="form.errors.email" />
            </div>
            <div>
                <label for="password" class="mb-1 block text-sm font-medium">Nova senha</label>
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
            <Button type="submit" label="Redefinir senha" :loading="form.processing" fluid />
        </form>
    </GuestLayout>
</template>
