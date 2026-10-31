<script setup lang="ts">
import type { Component } from 'vue';
import Heading from '@/components/Heading.vue';

/**
 * Bloco das telas de configurações: um `.adm-card` com ícone, título e
 * descrição no topo e o conteúdo logo abaixo. `tone="danger"` é a zona de
 * perigo (excluir conta), com borda e ícone nos tokens de erro.
 */
const { tone = 'default' } = defineProps<{
    title: string;
    description?: string;
    icon?: Component;
    tone?: 'default' | 'danger';
}>();
</script>

<template>
    <section
        :class="[
            'adm-card p-5 sm:p-6',
            tone === 'danger' && 'border-destructive/30',
        ]"
    >
        <header class="flex items-start gap-3.5">
            <span
                v-if="icon"
                :class="[
                    'grid size-10 shrink-0 place-items-center rounded-xl',
                    tone === 'danger'
                        ? 'bg-danger-soft text-danger-soft-foreground'
                        : 'bg-accent text-accent-foreground',
                ]"
            >
                <component :is="icon" class="size-5" />
            </span>
            <Heading
                variant="small"
                :title="title"
                :description="description"
                class="min-w-0 flex-1 pt-0.5"
            />
        </header>

        <div class="mt-5">
            <slot />
        </div>
    </section>
</template>
