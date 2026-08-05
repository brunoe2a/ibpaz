<script setup lang="ts">
import { computed } from 'vue';
import SearchableSelect from '@/components/ui/searchable-select/SearchableSelect.vue';
import { usePermissoes } from '@/composables/usePermissoes';

/**
 * Select de congregação — usado por todos os módulos do IBPaz.
 *
 * Quem está preso a uma congregação (não é administrador nem pastor) vê só a
 * dela: o campo continua na tela, mas sem opção de trocar. Assim a mesma tela
 * serve para os dois perfis sem `v-if` espalhado por página.
 */
export type OpcaoCongregacao = {
    id: number;
    nome: string;
    tipo?: string;
    ativa?: boolean;
};

const props = withDefaults(
    defineProps<{
        modelValue: number | null;
        congregacoes: OpcaoCongregacao[];
        /** Mostra a opção "Todas" (para filtros de listagem). */
        permitirTodas?: boolean;
        rotuloTodas?: string;
        placeholder?: string;
        /** Esconde as congregações inativas (padrão em formulários). */
        somenteAtivas?: boolean;
    }>(),
    {
        permitirTodas: false,
        rotuloTodas: 'Todas as congregações',
        placeholder: 'Selecione a congregação...',
        somenteAtivas: true,
    },
);

const emit = defineEmits<{ 'update:modelValue': [valor: number | null] }>();

const { veTodasCongregacoes, congregacaoId } = usePermissoes();

const opcoes = computed(() =>
    props.congregacoes
        .filter((c) => {
            if (!veTodasCongregacoes.value) {
                return c.id === congregacaoId.value;
            }

            return props.somenteAtivas ? c.ativa !== false : true;
        })
        .map((c) => ({ value: String(c.id), label: c.nome })),
);

const valorInterno = computed({
    get: () => (props.modelValue === null ? '' : String(props.modelValue)),
    set: (valor: string) =>
        emit('update:modelValue', valor === '' ? null : Number(valor)),
});
</script>

<template>
    <SearchableSelect
        v-model="valorInterno"
        :options="opcoes"
        :placeholder="placeholder"
        :allow-empty="permitirTodas"
        :empty-label="rotuloTodas"
    />
</template>
