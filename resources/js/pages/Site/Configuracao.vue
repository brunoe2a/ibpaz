<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';

type Item = { titulo: string; texto: string };

defineProps<{
    congregacao_id: number;
    congregacoes: { id: number; nome: string; tipo: string }[];
    configuracao: {
        apresentacao: string | null;
        missao: string | null;
        visao: string | null;
        valores: Item[];
        notas: Item[];
        whatsapp: string | null;
        instagram_url: string | null;
        facebook_url: string | null;
        youtube_url: string | null;
        grupo_whatsapp_url: string | null;
        mapa_url: string | null;
        latitude: string | null;
        longitude: string | null;
        pix_tipo: string | null;
        pix_chave: string | null;
        pix_recebedor: string | null;
        cnpj: string | null;
        pix_qr_url: string | null;
        pg_coordenacao_nome: string | null;
        pg_coordenacao_whatsapp: string | null;
        pg_texto: string | null;
    };
    podeGerenciarTokens: boolean;
    tokens: {
        id: number;
        nome: string;
        created_at: string | null;
        ultimo_uso_em: string | null;
        revogado_em: string | null;
    }[] | null;
}>();
</script>

<template>
    <Head title="Configuração do site" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero title="Configuração" title-accent=" do site" />
    </div>
</template>
