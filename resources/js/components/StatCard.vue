<script setup lang="ts">
import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        label: string;
        value: string;
        icon: Component;
        tone?: 'primary' | 'success' | 'warning' | 'danger' | 'info' | 'purple';
        unit?: string;
        delta?: string;
        deltaDirection?: 'up' | 'down' | 'steady';
        footer?: string;
        /** Para grade estreita no celular: rótulo inteiro, abaixo do ícone. */
        compacto?: boolean;
    }>(),
    {
        tone: 'primary',
        deltaDirection: 'up',
    },
);

type Tone = NonNullable<typeof props.tone>;
type Dir = NonNullable<typeof props.deltaDirection>;

// Mapas ESTÁTICOS (Tailwind v4 não detecta classes concatenadas).
const glowClass: Record<Tone, string> = {
    primary: 'text-primary',
    success: 'text-success',
    warning: 'text-warning',
    danger: 'text-destructive',
    info: 'text-info',
    purple: 'text-[var(--purple)]',
};
const iconClass: Record<Tone, string> = {
    primary: 'bg-accent text-primary',
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-destructive',
    info: 'bg-info-soft text-info',
    purple: 'bg-[var(--purple-soft)] text-[var(--purple)]',
};
const pillClass: Record<Dir, string> = {
    up: 'bg-success-soft text-success',
    down: 'bg-danger-soft text-destructive',
    steady: 'bg-info-soft text-info',
};
const arrowClass: Record<Dir, string> = {
    up: 'text-success',
    down: 'text-destructive',
    steady: 'text-muted-foreground',
};

const DeltaIcon = computed(() =>
    props.deltaDirection === 'down'
        ? ArrowDownRight
        : props.deltaDirection === 'steady'
          ? Minus
          : ArrowUpRight,
);
</script>

<template>
    <article
        :class="[
            'group relative flex flex-col gap-3.5 overflow-hidden rounded-[14px] border border-border bg-card p-[22px] pb-5 shadow-sm shadow-black/[0.03] transition-[transform,box-shadow] duration-200 hover:-translate-y-0.5 hover:shadow-lg',
            compacto && 'max-sm:gap-2 max-sm:p-3',
            glowClass[tone],
        ]"
    >
        <!-- glow de canto (tingido pela cor do tone via currentColor) -->
        <span
            aria-hidden="true"
            class="pointer-events-none absolute top-0 right-0 h-44 w-44 bg-[radial-gradient(circle_at_top_right,currentColor,transparent_65%)] opacity-[0.07]"
        />

        <div class="relative flex items-center justify-between gap-3">
            <div
                :class="[
                    'flex min-w-0 items-center gap-3',
                    compacto &&
                        'max-sm:flex-col max-sm:items-start max-sm:gap-2',
                ]"
            >
                <div
                    :class="[
                        'grid size-8 shrink-0 place-items-center rounded-[9px]',
                        iconClass[tone],
                    ]"
                >
                    <component :is="icon" class="size-[18px] stroke-[1.85]" />
                </div>
                <span
                    :class="[
                        'truncate text-[13px] font-medium text-muted-foreground',
                        compacto && 'max-sm:whitespace-normal',
                    ]"
                >
                    {{ label }}
                </span>
            </div>
            <span
                v-if="delta"
                :class="[
                    'inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-1 font-mono text-[10.5px] font-medium',
                    pillClass[deltaDirection],
                ]"
            >
                <component :is="DeltaIcon" class="size-3 stroke-[2.2]" />
                {{ delta }}
            </span>
        </div>

        <div
            class="relative flex items-baseline font-display text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground"
        >
            <span class="truncate">{{ value }}</span>
            <sup
                v-if="unit"
                class="ml-0.5 align-top text-[16px] font-medium text-muted-foreground"
            >
                {{ unit }}
            </sup>
        </div>

        <div
            v-if="footer"
            class="relative mt-auto flex items-center gap-1.5 border-t border-dashed border-[color:var(--border-soft)] pt-3 text-[12px] font-medium text-muted-foreground"
        >
            <component
                :is="DeltaIcon"
                v-if="delta"
                :class="[
                    'size-[11px] shrink-0 stroke-[2.2]',
                    arrowClass[deltaDirection],
                ]"
            />
            <span class="truncate">{{ footer }}</span>
        </div>
    </article>
</template>
