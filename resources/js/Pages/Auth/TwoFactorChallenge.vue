<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputOtp from 'primevue/inputotp';
import InputText from 'primevue/inputtext';
import { ref } from 'vue';

import FieldError from '@/Components/FieldError.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const useRecovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });

function toggle(): void {
    useRecovery.value = !useRecovery.value;
    form.reset();
    form.clearErrors();
}
</script>

<template>
    <GuestLayout
        title="Verificação em duas etapas"
        :subtitle="
            useRecovery ? 'Informe um dos seus códigos de recuperação' : 'Informe o código do seu app autenticador'
        "
    >
        <form class="flex flex-col gap-4" @submit.prevent="form.post('/two-factor-challenge')">
            <div v-if="!useRecovery" class="flex flex-col items-center">
                <InputOtp v-model="form.code" :length="6" integer-only />
                <FieldError :message="form.errors.code" />
            </div>
            <div v-else>
                <InputText v-model="form.recovery_code" autocomplete="one-time-code" fluid autofocus />
                <FieldError :message="form.errors.recovery_code" />
            </div>
            <Button type="submit" label="Confirmar" :loading="form.processing" fluid />
            <Button
                type="button"
                :label="useRecovery ? 'Usar código do autenticador' : 'Usar código de recuperação'"
                text
                size="small"
                @click="toggle"
            />
        </form>
    </GuestLayout>
</template>
