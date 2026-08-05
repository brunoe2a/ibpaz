<script setup lang="ts">
import { computed } from 'vue';

export type TomStatus =
    'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'purple';

const props = withDefaults(
    defineProps<{
        /**
         * Aceita `string` porque na maioria das telas o tom vem do servidor
         * (enum -> tom). Um valor desconhecido cai em `neutral` em vez de
         * renderizar uma tag sem cor nenhuma.
         */
        tone?: TomStatus | string;
    }>(),
    { tone: 'neutral' },
);

// Mapa ESTÁTICO (Tailwind v4 não detecta classes concatenadas).
const toneClasses: Record<TomStatus, string> = {
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-destructive',
    info: 'bg-info-soft text-info',
    neutral: 'bg-muted text-muted-foreground',
    purple: 'bg-[var(--purple-soft)] text-[var(--purple)]',
};

const classe = computed(
    () => toneClasses[props.tone as TomStatus] ?? toneClasses.neutral,
);
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[10.5px] font-semibold tracking-[0.02em] whitespace-nowrap',
            classe,
        ]"
    >
        <slot />
    </span>
</template>
