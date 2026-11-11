<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Password from 'primevue/password';

import FieldError from '@/Components/FieldError.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const form = useForm({ password: '' });

function submit(): void {
    form.post('/user/confirm-password', { onFinish: () => form.reset() });
}
</script>

<template>
    <GuestLayout title="Confirme sua senha" subtitle="Esta é uma área protegida. Confirme sua senha para continuar.">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <div>
                <Password
                    v-model="form.password"
                    input-id="password"
                    :feedback="false"
                    toggle-mask
                    fluid
                    autofocus
                    autocomplete="current-password"
                    :invalid="!!form.errors.password"
                />
                <FieldError :message="form.errors.password" />
            </div>
            <Button type="submit" label="Confirmar" :loading="form.processing" fluid />
        </form>
    </GuestLayout>
</template>
