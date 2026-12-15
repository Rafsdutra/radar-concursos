<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Card from 'primevue/card';
import InputOtp from 'primevue/inputotp';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Password from 'primevue/password';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import { ref } from 'vue';

import FieldError from '@/Components/FieldError.vue';
import { useTheme } from '@/composables/useTheme';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps<{ twoFactorEnabled: boolean; twoFactorConfirmed: boolean }>();

const page = usePage();
const user = page.props.auth.user!;
const { isLight } = useTheme();

// --- Perfil ---------------------------------------------------------------
const profile = useForm({ name: user.name, email: user.email });

function saveProfile(): void {
    profile.put('/user/profile-information', { errorBag: 'updateProfileInformation', preserveScroll: true });
}

// --- Senha ----------------------------------------------------------------
const password = useForm({ current_password: '', password: '', password_confirmation: '' });

function savePassword(): void {
    password.put('/user/password', {
        errorBag: 'updatePassword',
        preserveScroll: true,
        onSuccess: () => password.reset(),
    });
}

// --- 2FA ------------------------------------------------------------------
const qrSvg = ref<string | null>(null);
const recoveryCodes = ref<string[]>([]);
const confirmForm = useForm({ code: '' });
const busy = ref(false);

async function getJson<T>(url: string): Promise<T> {
    const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return (await res.json()) as T;
}

async function loadSetup(): Promise<void> {
    qrSvg.value = (await getJson<{ svg: string }>('/user/two-factor-qr-code')).svg;
}

async function loadRecoveryCodes(): Promise<void> {
    recoveryCodes.value = await getJson<string[]>('/user/two-factor-recovery-codes');
}

function enable2fa(): void {
    busy.value = true;
    router.post(
        '/user/two-factor-authentication',
        {},
        {
            preserveScroll: true,
            onSuccess: () => void loadSetup(),
            onFinish: () => (busy.value = false),
        },
    );
}

function confirm2fa(): void {
    confirmForm.post('/user/confirmed-two-factor-authentication', {
        errorBag: 'confirmTwoFactorAuthentication',
        preserveScroll: true,
        onSuccess: () => {
            qrSvg.value = null;
            void loadRecoveryCodes();
        },
    });
}

function regenerateCodes(): void {
    router.post(
        '/user/two-factor-recovery-codes',
        {},
        { preserveScroll: true, onSuccess: () => void loadRecoveryCodes() },
    );
}

function disable2fa(): void {
    router.delete('/user/two-factor-authentication', {
        preserveScroll: true,
        onSuccess: () => {
            qrSvg.value = null;
            recoveryCodes.value = [];
        },
    });
}

if (props.twoFactorEnabled && !props.twoFactorConfirmed) void loadSetup();
</script>

<template>
    <AppLayout title="Conta">
        <div class="mx-auto flex max-w-2xl flex-col gap-4">
            <!-- No celular a barra lateral (com o "Sair") fica escondida: a sessão é encerrada daqui. -->
            <Card class="shadow-none">
                <template #content>
                    <div class="flex items-center justify-between gap-4">
                        <div class="min-w-0 text-sm">
                            <p class="truncate font-semibold">{{ user.name }}</p>
                            <p class="truncate text-surface-500">{{ user.email }}</p>
                        </div>
                        <Button
                            label="Sair"
                            icon="pi pi-sign-out"
                            severity="secondary"
                            outlined
                            size="small"
                            data-testid="logout"
                            @click="router.post('/logout')"
                        />
                    </div>
                </template>
            </Card>

            <Card v-if="user.is_admin" class="shadow-none">
                <template #title><span class="text-base">Administração</span></template>
                <template #content>
                    <nav class="flex flex-col gap-2 text-sm">
                        <Link :href="route('admin.review.index')" class="text-primary hover:underline">
                            <i class="pi pi-check-square mr-2" />Revisão de extração
                        </Link>
                        <Link :href="route('admin.duplicates.index')" class="text-primary hover:underline">
                            <i class="pi pi-clone mr-2" />Concursos duplicados
                        </Link>
                        <Link :href="route('admin.sources.index')" class="text-primary hover:underline">
                            <i class="pi pi-server mr-2" />Fontes de coleta
                        </Link>
                        <Link :href="route('admin.criteria.edit')" class="text-primary hover:underline">
                            <i class="pi pi-cog mr-2" />Critérios globais de interesse
                        </Link>
                        <a href="/horizon" class="text-primary hover:underline"
                            ><i class="pi pi-chart-line mr-2" />Filas (Horizon)</a
                        >
                    </nav>
                </template>
            </Card>

            <Card class="shadow-none">
                <template #title><span class="text-base">Aparência</span></template>
                <template #content>
                    <div class="flex items-center justify-between gap-4">
                        <label for="light-theme" class="text-sm">
                            <span class="block font-medium">Tema claro</span>
                            <span class="text-surface-500"
                                >O escuro é o padrão. A escolha fica salva neste navegador.</span
                            >
                        </label>
                        <ToggleSwitch v-model="isLight" input-id="light-theme" />
                    </div>
                </template>
            </Card>

            <Card class="shadow-none">
                <template #title><span class="text-base">Perfil</span></template>
                <template #content>
                    <form class="flex flex-col gap-4" @submit.prevent="saveProfile">
                        <div>
                            <label for="name" class="mb-1 block text-sm font-medium">Nome</label>
                            <InputText id="name" v-model="profile.name" fluid :invalid="!!profile.errors.name" />
                            <FieldError :message="profile.errors.name" />
                        </div>
                        <div>
                            <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
                            <InputText
                                id="email"
                                v-model="profile.email"
                                type="email"
                                fluid
                                :invalid="!!profile.errors.email"
                            />
                            <FieldError :message="profile.errors.email" />
                        </div>
                        <div class="flex items-center gap-3">
                            <Button type="submit" label="Salvar" :loading="profile.processing" />
                            <span v-if="profile.recentlySuccessful" class="text-sm text-surface-500">Salvo.</span>
                        </div>
                    </form>
                </template>
            </Card>

            <Card class="shadow-none">
                <template #title><span class="text-base">Senha</span></template>
                <template #content>
                    <form class="flex flex-col gap-4" @submit.prevent="savePassword">
                        <div>
                            <label for="current_password" class="mb-1 block text-sm font-medium">Senha atual</label>
                            <Password
                                v-model="password.current_password"
                                input-id="current_password"
                                :feedback="false"
                                toggle-mask
                                fluid
                                autocomplete="current-password"
                                :invalid="!!password.errors.current_password"
                            />
                            <FieldError :message="password.errors.current_password" />
                        </div>
                        <div>
                            <label for="new_password" class="mb-1 block text-sm font-medium">Nova senha</label>
                            <Password
                                v-model="password.password"
                                input-id="new_password"
                                toggle-mask
                                fluid
                                autocomplete="new-password"
                                :invalid="!!password.errors.password"
                            />
                            <FieldError :message="password.errors.password" />
                        </div>
                        <div>
                            <label for="password_confirmation" class="mb-1 block text-sm font-medium"
                                >Confirmar nova senha</label
                            >
                            <Password
                                v-model="password.password_confirmation"
                                input-id="password_confirmation"
                                :feedback="false"
                                toggle-mask
                                fluid
                                autocomplete="new-password"
                            />
                        </div>
                        <div class="flex items-center gap-3">
                            <Button type="submit" label="Alterar senha" :loading="password.processing" />
                            <span v-if="password.recentlySuccessful" class="text-sm text-surface-500"
                                >Senha alterada.</span
                            >
                        </div>
                    </form>
                </template>
            </Card>

            <Card class="shadow-none">
                <template #title>
                    <div class="flex items-center gap-2 text-base">
                        Verificação em duas etapas
                        <Tag v-if="twoFactorConfirmed" value="Ativa" severity="success" />
                        <Tag v-else value="Inativa" severity="secondary" />
                    </div>
                </template>
                <template #content>
                    <p class="mb-4 text-sm text-surface-500 dark:text-surface-400">
                        Opcional. Ao ativar, além da senha será pedido um código do seu app autenticador (Google
                        Authenticator, 1Password, Authy...).
                    </p>

                    <Button
                        v-if="!twoFactorEnabled"
                        label="Ativar"
                        icon="pi pi-shield"
                        :loading="busy"
                        @click="enable2fa"
                    />

                    <div v-else-if="!twoFactorConfirmed" class="flex flex-col gap-4">
                        <p class="text-sm">Escaneie o QR code no app autenticador e informe o código gerado:</p>
                        <!-- eslint-disable-next-line vue/no-v-html -- SVG gerado pelo Fortify no servidor -->
                        <div v-if="qrSvg" class="w-fit rounded-lg bg-white p-3" v-html="qrSvg" />
                        <form class="flex flex-col items-start gap-3" @submit.prevent="confirm2fa">
                            <InputOtp v-model="confirmForm.code" :length="6" integer-only />
                            <FieldError :message="confirmForm.errors.code" />
                            <div class="flex gap-2">
                                <Button type="submit" label="Confirmar" :loading="confirmForm.processing" />
                                <Button label="Cancelar" severity="secondary" text @click="disable2fa" />
                            </div>
                        </form>
                    </div>

                    <div v-else class="flex flex-col gap-4">
                        <Message v-if="recoveryCodes.length" severity="warn">
                            Guarde estes códigos de recuperação num lugar seguro. Cada um pode ser usado uma vez caso
                            você perca acesso ao autenticador.
                        </Message>
                        <ul
                            v-if="recoveryCodes.length"
                            class="grid grid-cols-2 gap-1 rounded-lg bg-surface-100 p-3 font-mono text-sm dark:bg-surface-800"
                        >
                            <li v-for="c in recoveryCodes" :key="c">{{ c }}</li>
                        </ul>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="!recoveryCodes.length"
                                label="Mostrar códigos de recuperação"
                                severity="secondary"
                                @click="loadRecoveryCodes"
                            />
                            <Button v-else label="Gerar novos códigos" severity="secondary" @click="regenerateCodes" />
                            <Button label="Desativar" severity="danger" outlined @click="disable2fa" />
                        </div>
                    </div>
                </template>
            </Card>
        </div>
    </AppLayout>
</template>
