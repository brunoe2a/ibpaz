<script setup lang="ts">
/**
 * Cabeçalho de página ou de seção.
 *
 * `default` abre a página inteira; `small` abre um bloco dentro dela. A API é
 * a mesma de antes — as telas que usam este componente não precisaram mudar.
 */
type Props = {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
});
</script>

<template>
    <header :class="variant === 'small' ? 'space-y-0.5' : 'mb-8 space-y-1'">
        <h2
            :class="
                variant === 'small'
                    ? 'adm-title text-base'
                    : 'adm-title text-xl'
            "
        >
            {{ title }}
        </h2>
        <p v-if="description" class="text-sm text-muted-foreground">
            {{ description }}
        </p>
    </header>
</template>
