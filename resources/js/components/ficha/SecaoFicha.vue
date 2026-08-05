<script setup lang="ts">
import type { Component } from 'vue';

/**
 * Seção de uma ficha longa (membro, candidato ao batismo).
 *
 * O `id` vira âncora — o índice lateral do formulário navega por ele, que é o
 * que torna uma ficha de 40 campos utilizável sem rolagem às cegas.
 */
defineProps<{
    id: string;
    titulo: string;
    descricao?: string;
    icone?: Component;
}>();
</script>

<template>
    <section :id="id" class="adm-card scroll-mt-24 p-5 sm:p-6">
        <header class="mb-5 flex items-start gap-3">
            <div
                v-if="icone"
                class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-accent text-primary"
            >
                <component :is="icone" class="size-[18px] stroke-[1.85]" />
            </div>
            <div class="flex flex-col gap-0.5">
                <h2 class="adm-title text-base">{{ titulo }}</h2>
                <p v-if="descricao" class="text-[12.5px] text-muted-foreground">
                    {{ descricao }}
                </p>
            </div>
        </header>

        <slot />
    </section>
</template>
