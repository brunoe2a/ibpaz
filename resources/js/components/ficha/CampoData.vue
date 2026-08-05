<script setup lang="ts">
import { computed } from 'vue';
import DatePicker from '@/components/DatePicker.vue';
import InputError from '@/components/InputError.vue';

const props = defineProps<{
    modelValue: string | null;
    label: string;
    error?: string;
    placeholder?: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [valor: string] }>();

const valor = computed({
    get: () => props.modelValue ?? '',
    set: (v: string) => emit('update:modelValue', v),
});
</script>

<template>
    <div>
        <label class="field-label">{{ label }}</label>
        <DatePicker
            v-model="valor"
            class="mt-1"
            :placeholder="placeholder ?? 'Selecione a data'"
            :error="Boolean(error)"
        />
        <InputError :message="error" />
    </div>
</template>
