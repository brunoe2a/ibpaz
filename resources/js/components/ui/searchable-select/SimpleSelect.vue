<script setup lang="ts">
import SearchableSelect from './SearchableSelect.vue';

interface Option {
    value: string;
    label: string;
}

/**
 * Select simples — mesmo desenho do select com pesquisa.
 *
 * É o substituto do `<select>` nativo, que renderiza com o visual do sistema
 * operacional e destoa do resto da tela (e, no Windows, ignora o tema escuro).
 *
 * Não há uma segunda implementação por baixo: este componente é o
 * `SearchableSelect`. Um comportamento, dois nomes — o nome escolhido diz ao
 * leitor que ali vai uma lista curta e fixa (enum, status, meses), enquanto o
 * `SearchableSelect` anuncia dado vindo do banco.
 *
 * A caixa de busca não depende do nome usado: ela aparece sozinha quando a
 * lista passa de 6 opções. Um `SimpleSelect` de meses, portanto, vem com
 * pesquisa. Para forçar, passar `searchable`.
 */
withDefaults(
    defineProps<{
        modelValue: string;
        options: Option[];
        placeholder?: string;
        allowEmpty?: boolean;
        emptyLabel?: string;
        disabled?: boolean;
        searchable?: boolean;
    }>(),
    // Ver o comentario no SearchableSelect: sem o `undefined` explicito, o Vue
    // converte a prop boolean omitida para `false` e a busca automatica morre.
    { searchable: undefined, disabled: false },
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
        :searchable="searchable"
        @update:model-value="$emit('update:modelValue', $event)"
    />
</template>
