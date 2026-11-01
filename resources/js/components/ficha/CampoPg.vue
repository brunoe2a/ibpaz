<script setup lang="ts">
import { computed } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import InputError from '@/components/InputError.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';

/**
 * "Pertence a um PG" e qual. A ficha guarda o nome do PG em texto, o mesmo
 * campo que a tela de PGs declarados confere para sugerir o vínculo.
 */
const props = defineProps<{
    pgs: { value: string; label: string }[];
    error?: string;
}>();

const pertence = defineModel<boolean>('pertence', { required: true });
const qual = defineModel<string | null>('qual', { required: true });

// Ficha antiga traz nome digitado à mão: ele continua aparecendo na lista.
const opcoes = computed(() =>
    qual.value && !props.pgs.some((pg) => pg.value === qual.value)
        ? [{ value: qual.value, label: qual.value }, ...props.pgs]
        : props.pgs,
);

const selecionado = computed({
    get: () => qual.value ?? '',
    set: (valor: string) => {
        qual.value = valor === '' ? null : valor;
    },
});

function alternar(marcado: boolean): void {
    pertence.value = marcado;

    if (!marcado) {
        qual.value = null;
    }
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <CheckboxField
            :model-value="pertence"
            label="Pertence a um PG"
            @update:model-value="alternar"
        />
        <div v-if="pertence" class="max-w-md">
            <label class="field-label">Qual PG</label>
            <div class="mt-1">
                <SearchableSelect
                    v-model="selecionado"
                    :options="opcoes"
                    allow-empty
                    empty-label="Ainda não sei"
                    placeholder="Selecione o PG..."
                />
            </div>
            <InputError :message="error" />
        </div>
    </div>
</template>
