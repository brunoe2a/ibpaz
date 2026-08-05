<script setup lang="ts">
withDefaults(
    defineProps<{
        tone?: 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'purple';
    }>(),
    { tone: 'neutral' },
);

// Mapa ESTÁTICO (Tailwind v4 não detecta classes concatenadas).
const toneClasses: Record<string, string> = {
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-destructive',
    info: 'bg-info-soft text-info',
    neutral: 'bg-muted text-muted-foreground',
    purple: 'bg-[var(--purple-soft)] text-[var(--purple)]',
};
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[10.5px] font-semibold tracking-[0.02em] whitespace-nowrap',
            toneClasses[tone],
        ]"
    >
        <slot />
    </span>
</template>
