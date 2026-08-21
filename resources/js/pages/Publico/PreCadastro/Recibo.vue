<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CheckCircle2 } from 'lucide-vue-next';
import PublicoLayout from '@/layouts/PublicoLayout.vue';

defineOptions({ layout: PublicoLayout });

defineProps<{ protocolo: string }>();
</script>

<template>
    <Head title="Ficha enviada" />

    <div class="mb-8">
        <p class="adm-eyebrow">Igreja Batista da Paz</p>
        <h1 class="adm-title">Ficha enviada</h1>
    </div>

    <div class="adm-card p-8 text-center">
        <div
            class="mx-auto grid size-14 place-items-center rounded-full bg-success-soft text-success"
        >
            <CheckCircle2 class="size-7" />
        </div>

        <p class="mt-5 text-lg font-medium">Recebemos sua ficha, obrigado!</p>

        <p class="mx-auto mt-2 max-w-sm text-sm text-muted-foreground">
            A secretaria da igreja vai conferir os dados antes de incluir seu
            cadastro. Você não precisa fazer mais nada — se for preciso, a
            secretaria entra em contato.
        </p>

        <div
            class="mt-6 inline-flex flex-col items-center gap-1 rounded-xl bg-secondary px-6 py-4"
        >
            <p class="adm-eyebrow">Protocolo</p>
            <p class="font-display text-2xl font-bold tracking-wide">
                {{ protocolo }}
            </p>
        </div>

        <p class="mt-4 text-xs text-muted-foreground">
            Guarde este número caso precise falar com a secretaria sobre sua
            ficha.
        </p>
    </div>
</template>
