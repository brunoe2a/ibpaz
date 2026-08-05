<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <p v-if="message" class="field-error mt-1">
        {{ message }}
    </p>
</template>
