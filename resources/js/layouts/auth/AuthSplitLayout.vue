<script setup lang="ts">
import { Church } from 'lucide-vue-next';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,420px)_1fr]">
        <!--
            Painel de marca. Some abaixo de `lg`: em tela de celular o que
            importa e o formulario, e a marca ja aparece no topo dele.
        -->
        <aside
            class="relative hidden flex-col justify-between bg-primary p-10 text-primary-foreground lg:flex dark:bg-card dark:text-card-foreground"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex aspect-square size-11 items-center justify-center rounded-xl bg-primary-foreground/15 dark:bg-card-foreground/15"
                >
                    <Church class="size-6 stroke-[1.9]" />
                </div>
                <div class="grid">
                    <span
                        class="font-display text-lg leading-tight font-bold tracking-[-0.01em]"
                    >
                        IBPaz
                    </span>
                    <span
                        class="font-mono text-[9px] tracking-[0.16em] text-primary-foreground/70 uppercase dark:text-card-foreground/70"
                    >
                        Igreja Batista da Paz
                    </span>
                </div>
            </div>

            <p
                class="max-w-[26ch] font-display text-2xl leading-snug font-bold tracking-[-0.02em]"
            >
                Gestão da igreja em um lugar só.
            </p>

            <p
                class="font-mono text-[10px] tracking-[0.16em] text-primary-foreground/60 uppercase dark:text-card-foreground/60"
            >
                Acesso restrito
            </p>
        </aside>

        <!-- Area do formulario -->
        <main class="flex items-center justify-center px-6 py-12">
            <div class="w-full max-w-[380px]">
                <!-- Marca compacta: so aparece onde o painel nao cabe. -->
                <div class="mb-8 flex items-center gap-2.5 lg:hidden">
                    <div
                        class="flex aspect-square size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                    >
                        <Church class="size-5 stroke-[1.9]" />
                    </div>
                    <div class="grid">
                        <span
                            class="font-display text-sm leading-tight font-bold tracking-[-0.01em]"
                        >
                            IBPaz
                        </span>
                        <span class="adm-eyebrow">Igreja Batista da Paz</span>
                    </div>
                </div>

                <div v-if="title || description" class="mb-7">
                    <h1 v-if="title" class="adm-title text-2xl">{{ title }}</h1>
                    <p
                        v-if="description"
                        class="mt-1.5 text-sm text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>

                <slot />
            </div>
        </main>
    </div>
</template>
