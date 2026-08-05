<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        title: string;
        titleAccent?: string;
        description?: string;
        eyebrow?: string;
    }>(),
    {},
);

// Eyebrow padrão = data atual (igual ao hero do Adminator).
const now = new Date();
const autoDate = [
    now.toLocaleDateString('pt-BR', { weekday: 'long' }),
    now.toLocaleDateString('pt-BR', { day: '2-digit', month: 'long' }),
    now.getFullYear(),
]
    .join(' · ')
    .toUpperCase();

const eyebrowText = computed(() => props.eyebrow ?? autoDate);
</script>

<template>
    <section
        class="flex flex-col items-start justify-between gap-5 lg:flex-row lg:items-end"
    >
        <div class="flex flex-col gap-2">
            <span class="adm-eyebrow">{{ eyebrowText }}</span>
            <h1
                class="font-display text-[clamp(26px,3vw,34px)] leading-[1.12] font-bold tracking-[-0.028em] text-foreground"
            >
                {{ title
                }}<template v-if="titleAccent">
                    <span class="text-primary">{{
                        titleAccent
                    }}</span></template
                >
            </h1>
            <p
                v-if="description"
                class="max-w-[60ch] text-sm leading-relaxed text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <div
            v-if="$slots.actions"
            class="flex shrink-0 flex-wrap items-center gap-2.5"
        >
            <slot name="actions" />
        </div>
    </section>
</template>
