<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <Head :title="title" />
    <main class="safe-top safe-bottom flex min-h-dvh items-center justify-center px-4 py-10">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex flex-col items-center gap-2 text-center">
                <span
                    class="flex size-12 items-center justify-center rounded-2xl bg-primary text-primary-contrast shadow-lg"
                    aria-hidden="true"
                >
                    <i class="pi pi-wifi text-xl" />
                </span>
                <h1 class="text-xl font-semibold">{{ title }}</h1>
                <p v-if="subtitle" class="text-sm text-surface-500 dark:text-surface-400">{{ subtitle }}</p>
            </div>
            <div
                class="rounded-2xl border border-surface-200 bg-surface-0 p-6 shadow-sm dark:border-surface-800 dark:bg-surface-900"
            >
                <slot />
            </div>
            <div class="mt-6 text-center text-sm text-surface-500 dark:text-surface-400">
                <slot name="footer" />
            </div>
        </div>
    </main>
</template>
