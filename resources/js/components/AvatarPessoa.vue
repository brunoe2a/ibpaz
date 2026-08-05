<script setup lang="ts">
import { computed } from 'vue';
import { useInitials } from '@/composables/useInitials';

const props = withDefaults(
    defineProps<{
        nome: string;
        url?: string | null;
        /** Tamanho em px do lado do quadrado. */
        tamanho?: number;
    }>(),
    { url: null, tamanho: 34 },
);

const { getInitials } = useInitials();

const iniciais = computed(() => getInitials(props.nome));

/**
 * Cor derivada do nome: a mesma pessoa recebe sempre o mesmo tom, o que ajuda a
 * bater o olho numa lista longa sem precisar ler o nome inteiro.
 */
const tons = [
    'bg-accent text-primary',
    'bg-success-soft text-success',
    'bg-warning-soft text-warning',
    'bg-info-soft text-info',
    'bg-[var(--purple-soft)] text-[var(--purple)]',
];

const tom = computed(() => {
    let soma = 0;

    for (const caractere of props.nome) {
        soma += caractere.charCodeAt(0);
    }

    return tons[soma % tons.length];
});
</script>

<template>
    <img
        v-if="url"
        :src="url"
        :alt="nome"
        :style="{ width: `${tamanho}px`, height: `${tamanho}px` }"
        class="shrink-0 rounded-full border border-border object-cover"
    />
    <span
        v-else
        :style="{
            width: `${tamanho}px`,
            height: `${tamanho}px`,
            fontSize: `${Math.round(tamanho * 0.36)}px`,
        }"
        :class="[
            'grid shrink-0 place-items-center rounded-full font-semibold',
            tom,
        ]"
    >
        {{ iniciais }}
    </span>
</template>
