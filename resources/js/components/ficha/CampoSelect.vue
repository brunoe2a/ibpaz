<script setup lang="ts">
import { computed, useId } from 'vue';
import InputError from '@/components/InputError.vue';

export type OpcaoSelect = { value: string; label: string };

const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        label: string;
        opcoes: readonly OpcaoSelect[];
        /** Rótulo da opção vazia. `null` remove a opção vazia. */
        rotuloVazio?: string | null;
        error?: string;
        dica?: string;
    }>(),
    { rotuloVazio: '—' },
);

const emit = defineEmits<{ 'update:modelValue': [valor: string] }>();

const id = useId();

const valor = computed({
    get: () => props.modelValue ?? '',
    set: (v: string) => emit('update:modelValue', v),
});
</script>

<template>
    <div>
        <label class="field-label" :for="id">{{ label }}</label>
        <select :id="id" v-model="valor" class="field-input mt-1">
            <option v-if="rotuloVazio !== null" value="">
                {{ rotuloVazio }}
            </option>
            <option
                v-for="opcao in opcoes"
                :key="opcao.value"
                :value="opcao.value"
            >
                {{ opcao.label }}
            </option>
        </select>
        <p
            v-if="dica && !error"
            class="mt-1 text-[11.5px] text-muted-foreground"
        >
            {{ dica }}
        </p>
        <InputError :message="error" />
    </div>
</template>
