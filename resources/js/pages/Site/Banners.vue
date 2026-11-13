<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';

defineProps<{
    congregacao_id: number;
    congregacoes: { id: number; nome: string; tipo: string }[];
    banners: {
        id: number;
        rotulo: string | null;
        titulo: string;
        texto: string | null;
        botao_texto: string | null;
        botao_url: string | null;
        imagem_url: string | null;
        ordem: number;
        ativo: boolean;
        inicio_em: string | null;
        fim_em: string | null;
    }[];
}>();
</script>

<template>
    <Head title="Banners do site" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero title="Ban" title-accent="ners" />
    </div>
</template>
