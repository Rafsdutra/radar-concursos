<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import AppLogo from '@/Components/AppLogo.vue';

defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <Head :title="title" />
    <main class="safe-top safe-bottom flex min-h-dvh items-center justify-center px-4 py-10">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex flex-col items-center gap-2 text-center">
                <AppLogo size="lg" />
                <h1 class="mt-2 text-xl font-semibold">{{ title }}</h1>
                <p v-if="subtitle" class="text-sm text-surface-500 dark:text-surface-400">{{ subtitle }}</p>
            </div>
            <div class="card p-6 shadow-sm">
                <slot />
            </div>
            <div class="mt-6 text-center text-sm text-surface-500 dark:text-surface-400">
                <slot name="footer" />
            </div>
        </div>
    </main>
</template>
