<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { formatarData } from '@/lib/mascaras';
import * as portalPg from '@/routes/portal/pg';

defineProps<{
    regiao: { id: number; nome: string };
    grupos: { id: number; nome: string; lider: string | null }[];
    pendentes: { id: number; nome: string; data: string }[];
    consolidado: {
        data: string;
        realizadas: number;
        nao_realizadas: number;
        total: number;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Meu portal', href: '/portal' },
            { title: 'Região', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="regiao.nome" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <h1 class="adm-title text-xl">Região {{ regiao.nome }}</h1>

        <section class="adm-card flex flex-col gap-2 p-4 text-sm">
            <h2 class="adm-title text-sm">PGs</h2>
            <Link
                v-for="grupo in grupos"
                :key="grupo.id"
                :href="portalPg.grupo.url(grupo.id)"
                class="flex justify-between gap-3 hover:text-primary"
            >
                <span>{{ grupo.nome }}</span>
                <span class="text-muted-foreground">{{ grupo.lider }}</span>
            </Link>
        </section>

        <section
            v-if="pendentes.length > 0"
            class="adm-card flex flex-col gap-1 p-4 text-sm"
        >
            <h2 class="adm-title text-sm">Relatórios pendentes</h2>
            <p v-for="item in pendentes" :key="item.id">
                {{ item.nome }} · {{ formatarData(item.data) }}
            </p>
        </section>

        <section class="adm-card flex flex-col gap-1 p-4 text-sm">
            <h2 class="adm-title text-sm">Consolidado da região</h2>
            <p v-for="linha in consolidado" :key="linha.data">
                {{ formatarData(linha.data) }} · {{ linha.realizadas }} reuniões
                · {{ linha.total }} pessoas
            </p>
        </section>
    </div>
</template>
