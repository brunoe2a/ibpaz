<script setup lang="ts">
import { vMaska } from 'maska/vue';
import { computed, useId } from 'vue';
import InputError from '@/components/InputError.vue';

/**
 * Campo de texto do padrão de formulário do design system.
 *
 * Existe porque as fichas do IBPaz têm dezenas de campos idênticos: repetir
 * `label` + `input` + `InputError` em cada um deixaria o formulário ilegível e
 * faria qualquer ajuste de estilo virar um mutirão de busca-e-substitui.
 */
const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        label: string;
        type?: string;
        placeholder?: string;
        error?: string;
        /** Máscara do `maska` — string única ou lista de formatos. */
        mascara?: string | string[];
        /** Limite de caracteres do `<input>` nativo (ex.: UF = 2). */
        maxlength?: string | number;
        dica?: string;
        autocomplete?: string;
        /** Campo somente leitura — usado quando o valor vem de um vínculo. */
        desabilitado?: boolean;
    }>(),
    { type: 'text', desabilitado: false },
);

const emit = defineEmits<{ 'update:modelValue': [valor: string] }>();

const id = useId();

const valor = computed({
    get: () => props.modelValue ?? '',
    set: (v: string) => emit('update:modelValue', v),
});

const opcoesMascara = computed(() =>
    props.mascara === undefined ? null : { mask: props.mascara },
);
</script>

<template>
    <div>
        <label class="field-label" :for="id">{{ label }}</label>
        <input
            v-if="opcoesMascara"
            :id="id"
            v-model="valor"
            v-maska="opcoesMascara"
            :type="type"
            :placeholder="placeholder"
            :autocomplete="autocomplete"
            :maxlength="maxlength"
            :disabled="desabilitado"
            class="field-input mt-1 disabled:cursor-not-allowed disabled:opacity-60"
        />
        <input
            v-else
            :id="id"
            v-model="valor"
            :type="type"
            :placeholder="placeholder"
            :autocomplete="autocomplete"
            :maxlength="maxlength"
            :disabled="desabilitado"
            class="field-input mt-1 disabled:cursor-not-allowed disabled:opacity-60"
        />
        <p
            v-if="dica && !error"
            class="mt-1 text-[11.5px] text-muted-foreground"
        >
            {{ dica }}
        </p>
        <InputError :message="error" />
    </div>
</template>
