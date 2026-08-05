<script setup lang="ts">
import { ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: number | string | null | undefined;
        error?: boolean;
        placeholder?: string;
        allowNegative?: boolean;
    }>(),
    {
        placeholder: '0,00',
        error: false,
        allowNegative: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', v: number): void;
}>();

const formatBRL = (v: number): string =>
    Math.abs(v).toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

// Converte o valor do model (número, "28.00" do backend, ou "1.234,56" pt-BR) em Number.
const toNumber = (v: unknown): number => {
    if (typeof v === 'number') {
        return Number.isNaN(v) ? 0 : v;
    }

    if (v == null || v === '') {
        return 0;
    }

    let s = String(v).trim();

    if (s.includes(',')) {
        s = s.replace(/\./g, '').replace(',', '.');
    }

    const n = parseFloat(s);

    return Number.isNaN(n) ? 0 : n;
};

// Lê os dígitos digitados como centavos.
const parseTyped = (s: string): number => {
    const negative = props.allowNegative && s.trim().startsWith('-');
    const cents = parseInt(s.replace(/\D/g, '') || '0', 10);

    return (cents / 100) * (negative ? -1 : 1);
};

const toDisplay = (n: number): string =>
    n ? (n < 0 ? '-' : '') + formatBRL(n) : '';

const display = ref(toDisplay(toNumber(props.modelValue)));

watch(
    () => props.modelValue,
    (v) => {
        if (Math.abs(toNumber(display.value) - toNumber(v)) > 0.0001) {
            display.value = toDisplay(toNumber(v));
        }
    },
);

const onInput = (e: Event) => {
    const el = e.target as HTMLInputElement;
    const value = parseTyped(el.value);
    emit('update:modelValue', value);
    display.value = toDisplay(value);
    el.value = display.value;
};

const onFocus = () => {
    if (toNumber(props.modelValue) === 0) {
        display.value = '';
    }
};

const onBlur = () => {
    display.value = toDisplay(toNumber(props.modelValue));
};
</script>

<template>
    <div class="relative">
        <span
            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-[13px] text-sm font-medium text-muted-foreground"
        >
            R$
        </span>
        <input
            :value="display"
            type="text"
            inputmode="numeric"
            :placeholder="placeholder"
            :class="[
                'field-input pl-10 font-medium tabular-nums',
                error && 'border-destructive ring-2 ring-destructive/20',
            ]"
            @input="onInput"
            @focus="onFocus"
            @blur="onBlur"
        />
    </div>
</template>
