<script setup lang="ts" generic="TValue extends string | number | boolean">
/**
 * Radio do design system "Adminator 2026". Construído sobre RadioGroupRoot /
 * RadioGroupItem / RadioGroupIndicator do reka-ui — navegação por setas,
 * roving tabindex e `aria-checked`/`role="radiogroup"` corretos vêm de
 * graça, não são reimplementados aqui.
 *
 * Espelha o `CheckboxField` (mesma caixa 20px, borda 1.5px, halo do estado
 * marcado, anel de foco, tipografia de rótulo). As únicas diferenças são as
 * que um radio exige de verdade: forma **circular** — o círculo é a
 * affordance que sinaliza "escolha uma" onde o quadrado do checkbox
 * sinaliza "marque quantas quiser" — e um **ponto preenchido** no centro
 * em vez do glifo de check.
 *
 * Diferença de API em relação ao `CheckboxField`: como radio é sempre um
 * grupo, o componente recebe `options` em vez de expor slots por item.
 *
 * O componente é genérico em `TValue` (`string | number | boolean`): com um tipo
 * fixo, o `v-model` de um campo `string` puro pararia de type-checar. Assim cada
 * uso infere `TValue` a partir do próprio `options`.
 *
 * O `RadioGroupRoot`/`RadioGroupItem` do reka-ui só aceitam `AcceptableValue`
 * (`string | number | bigint | Record<string, any> | null` — sem booleano) no
 * `value`/`model-value`. Por isso o valor real de cada opção nunca é passado
 * direto pro primitivo: cada opção vira uma string ("fio") via `String()`
 * só para navegar o `RadioGroupItem`, e o valor de verdade (`option.value`,
 * podendo ser string/number/boolean) é recuperado de volta em
 * `props.options` quando o primitivo emite a seleção. `model` (o `v-model`
 * exposto pra fora) nunca vê a string — só o `TValue` original.
 *
 * Copiado do `alugia`. Ajuste de design system vale para os dois.
 */
import { RadioGroupIndicator, RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

type RadioFieldOption<T> = {
    value: T;
    label: string;
    description?: string;
};

const props = withDefaults(
    defineProps<{
        options: RadioFieldOption<TValue>[];
        name?: string;
        error?: string;
        disabled?: boolean;
        orientation?: 'vertical' | 'horizontal';
        class?: HTMLAttributes['class'];
    }>(),
    {
        disabled: false,
        orientation: 'vertical',
    },
);

const model = defineModel<TValue>();

// Ponte entre `TValue` (podendo ser boolean) e o `AcceptableValue` que o
// reka-ui aceita (sem boolean) — ver comentário acima.
const wireModel = computed<string | undefined>(() =>
    model.value === undefined ? undefined : String(model.value),
);

function onWireUpdate(
    wire: string | number | bigint | Record<string, unknown> | null | undefined,
) {
    if (wire === null || wire === undefined) {
        return;
    }

    const found = props.options.find(
        (option) => String(option.value) === String(wire),
    );

    if (found) {
        model.value = found.value;
    }
}
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <RadioGroupRoot
            :model-value="wireModel"
            @update:model-value="onWireUpdate"
            :name="props.name"
            :disabled="props.disabled"
            :orientation="props.orientation"
            :class="[
                'flex gap-x-4 gap-y-2.5',
                props.orientation === 'horizontal'
                    ? 'flex-row flex-wrap'
                    : 'flex-col',
                props.class,
            ]"
        >
            <label
                v-for="option in props.options"
                :key="String(option.value)"
                :class="[
                    'flex items-start gap-2.5',
                    props.disabled
                        ? 'cursor-not-allowed opacity-50'
                        : 'cursor-pointer',
                ]"
            >
                <RadioGroupItem
                    :value="String(option.value)"
                    :aria-invalid="!!props.error"
                    :aria-label="option.label"
                    :class="
                        cn(
                            'mt-px flex size-5 shrink-0 items-center justify-center rounded-full border-[1.5px] border-border bg-card',
                            'transition-[background-color,border-color,box-shadow] duration-150 ease-out motion-reduce:transition-none',
                            // Hover só preenche o círculo quando ele ainda não está
                            // selecionado — selecionado, a borda + o ponto já bastam.
                            'hover:border-primary/50 [&:not([data-state=checked]):hover]:bg-primary/8',
                            // Halo do estado marcado: box-shadow (não `ring-*`) para não
                            // brigar com o anel de foco — os dois se somam quando
                            // selecionado + focado.
                            'data-[state=checked]:border-primary data-[state=checked]:shadow-[0_0_0_4px_color-mix(in_oklab,var(--primary)_20%,transparent)]',
                            'outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/20',
                            'aria-invalid:border-destructive',
                            'cursor-pointer disabled:cursor-not-allowed',
                        )
                    "
                >
                    <RadioGroupIndicator class="grid place-content-center">
                        <span
                            class="radio-field__dot size-2.5 rounded-full bg-primary"
                        />
                    </RadioGroupIndicator>
                </RadioGroupItem>

                <span class="flex flex-col gap-0.5 pt-px select-none">
                    <span
                        :class="[
                            'font-sans text-sm text-foreground',
                            model === option.value && 'font-medium',
                        ]"
                    >
                        {{ option.label }}
                    </span>
                    <span
                        v-if="option.description"
                        class="text-xs text-muted-foreground"
                    >
                        {{ option.description }}
                    </span>
                </span>
            </label>
        </RadioGroupRoot>

        <p v-if="error" class="field-error">{{ error }}</p>
    </div>
</template>

<style scoped>
/* Única animação de entrada: o ponto aparece com leve escala. Nada de
   press/active scale, ripple ou stroke-draw aqui — mesmo orçamento de
   movimento do CheckboxField. */
.radio-field__dot {
    animation: radio-field-pop 120ms ease-out;
}

@keyframes radio-field-pop {
    from {
        opacity: 0;
        transform: scale(0.6);
    }
    to {
        opacity: 1;
        transform: scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .radio-field__dot {
        animation: none;
    }
}
</style>
