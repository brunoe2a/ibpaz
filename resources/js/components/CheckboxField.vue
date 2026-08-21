<script setup lang="ts">
/**
 * Checkbox do design system "Adminator 2026". Construído sobre CheckboxRoot /
 * CheckboxIndicator do reka-ui — acessibilidade (teclado, aria-checked,
 * indeterminate) vem de graça, não é reimplementada aqui.
 *
 * Este componente é NOVO no alugia: ainda não existe equivalente em `ibpaz`
 * nem em `newe2afoods`. Ao propagar ajustes do design system para os apps
 * irmãos, replicar este componente nos dois — mesmo tratamento dado
 * recentemente aos tokens de contraste.
 */
import { Check } from 'lucide-vue-next';
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        label: string;
        description?: string;
        error?: string;
        disabled?: boolean;
        /**
         * Some o texto do rótulo visualmente, mantendo-o para leitor de tela
         * (o `aria-label` do controle continua vindo de `label`). Uso: grades
         * densas onde a coluna/linha já identifica a ação — ver
         * `MatrizPermissoes.vue`, que ouve "Excluir — Imóveis" sem mostrar
         * texto repetido em cada célula.
         */
        hideLabel?: boolean;
        class?: HTMLAttributes['class'];
    }>(),
    {
        disabled: false,
        hideLabel: false,
    },
);

const checked = defineModel<boolean>({ required: true });

// `label`/`description` cobrem o caso comum (texto puro). Os slots
// `#label` e `#description`, opcionais, existem só para os poucos casos
// com conteúdo rico (ex.: link para os Termos de Uso) — quando usados, a
// prop `label` continua alimentando o aria-label do controle.
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label
            :class="[
                'flex items-start gap-2.5',
                props.disabled
                    ? 'cursor-not-allowed opacity-50'
                    : 'cursor-pointer',
            ]"
        >
            <CheckboxRoot
                v-model="checked"
                :disabled="props.disabled"
                :aria-invalid="!!props.error"
                :aria-label="label"
                :class="
                    cn(
                        'mt-px flex size-5 shrink-0 items-center justify-center rounded-[7px] border-[1.5px] border-border bg-card',
                        'transition-[background-color,border-color,box-shadow] duration-150 ease-out motion-reduce:transition-none',
                        // Hover só preenche a caixa quando ela ainda não está marcada —
                        // marcada, o preenchimento sólido do checked já vence.
                        'hover:border-primary/50 [&:not([data-state=checked]):hover]:bg-primary/8',
                        // Halo do estado marcado: box-shadow (não `ring-*`) para não brigar
                        // com o anel de foco — os dois se somam quando marcado + focado.
                        'data-[state=checked]:border-primary data-[state=checked]:bg-primary data-[state=checked]:shadow-[0_0_0_4px_color-mix(in_oklab,var(--primary)_20%,transparent)]',
                        'outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/20',
                        'aria-invalid:border-destructive',
                        'cursor-pointer disabled:cursor-not-allowed',
                        props.class,
                    )
                "
            >
                <CheckboxIndicator
                    class="grid place-content-center text-primary-foreground"
                >
                    <Check
                        class="checkbox-field__icon size-3.5"
                        stroke-width="2.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </CheckboxIndicator>
            </CheckboxRoot>

            <span
                :class="[
                    'flex flex-col gap-0.5 pt-px select-none',
                    hideLabel && 'sr-only',
                ]"
            >
                <span
                    :class="[
                        'font-sans text-sm text-foreground',
                        checked && 'font-medium',
                    ]"
                >
                    <slot name="label">{{ label }}</slot>
                </span>
                <span
                    v-if="description || $slots.description"
                    class="text-xs text-muted-foreground"
                >
                    <slot name="description">{{ description }}</slot>
                </span>
            </span>
        </label>

        <p v-if="error" class="field-error">{{ error }}</p>
    </div>
</template>

<style scoped>
/* Única animação de entrada: o ícone de check aparece com leve escala.
   Nada de press/active scale, ripple ou stroke-draw aqui. */
.checkbox-field__icon {
    animation: checkbox-field-pop 120ms ease-out;
}

@keyframes checkbox-field-pop {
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
    .checkbox-field__icon {
        animation: none;
    }
}
</style>
