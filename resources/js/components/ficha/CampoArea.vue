<script setup lang="ts">
import { computed, useId } from 'vue';
import InputError from '@/components/InputError.vue';

const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        label: string;
        placeholder?: string;
        error?: string;
        dica?: string;
        linhas?: number;
    }>(),
    { linhas: 3 },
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
        <textarea
            :id="id"
            v-model="valor"
            :rows="linhas"
            :placeholder="placeholder"
            class="field-input mt-1 resize-y"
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
