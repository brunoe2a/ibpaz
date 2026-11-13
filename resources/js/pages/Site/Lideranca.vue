<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';

defineProps<{
    congregacao_id: number;
    congregacoes: { id: number; nome: string; tipo: string }[];
    lideres: {
        id: number;
        membro_id: number | null;
        nome: string;
        cargo: string;
        descricao: string | null;
        foto_url: string | null;
        instagram: string | null;
        ordem: number;
        ativo: boolean;
    }[];
    membros: { value: string; label: string; congregacao_id: number }[];
}>();
</script>

<template>
    <Head title="Liderança do site" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero title="Lide" title-accent="rança" />
    </div>
</template>
