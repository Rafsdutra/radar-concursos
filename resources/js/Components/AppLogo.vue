<script setup lang="ts">
withDefaults(defineProps<{ size?: 'sm' | 'lg' }>(), { size: 'sm' });
</script>

<template>
    <span
        class="bg-brand flex shrink-0 items-center justify-center text-white shadow-[0_6px_18px_-6px_rgba(142,54,166,0.7)]"
        :class="size === 'lg' ? 'size-12 rounded-2xl' : 'size-9 rounded-xl'"
        aria-hidden="true"
    >
        <i class="pi pi-building-columns" :class="size === 'lg' ? 'text-xl' : 'text-base'" />
    </span>
</template>
