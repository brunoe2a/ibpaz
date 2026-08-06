<script setup lang="ts">
import SearchableSelect from './SearchableSelect.vue';

interface Option {
    value: string;
    label: string;
}

/**
 * Select simples — mesmo desenho do select com pesquisa, sem a caixa de busca.
 *
 * É o substituto do `<select>` nativo, que renderiza com o visual do sistema
 * operacional e destoa do resto da tela (e, no Windows, ignora o tema escuro).
 *
 * Não há uma segunda implementação por baixo: este componente é o
 * `SearchableSelect` com `searchable = false`. Um comportamento, dois nomes —
 * a lista curta não ganha um campo de busca inútil, e a longa continua com o
 * mesmo dropdown.
 */
withDefaults(
    defineProps<{
        modelValue: string;
        options: Option[];
        placeholder?: string;
        allowEmpty?: boolean;
        emptyLabel?: string;
        disabled?: boolean;
    }>(),
    { disabled: false },
);

defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <SearchableSelect
        :model-value="modelValue"
        :options="options"
        :placeholder="placeholder"
        :allow-empty="allowEmpty"
        :empty-label="emptyLabel"
        :disabled="disabled"
        :searchable="false"
        @update:model-value="$emit('update:modelValue', $event)"
    />
</template>
