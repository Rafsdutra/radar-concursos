<script setup lang="ts">
defineProps<{ message?: string }>();
</script>

<template>
    <small v-if="message" class="mt-1 block text-sm text-red-500" role="alert">{{ message }}</small>
</template>
