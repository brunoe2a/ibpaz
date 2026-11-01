<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';
import RelatorioPgForm from '@/components/pg/RelatorioPgForm.vue';
import type {
    ParticipanteDoRelatorio,
    RelatorioGravado,
    TemaDoRelatorio,
} from '@/components/pg/RelatorioPgForm.vue';
import { formatarData } from '@/lib/mascaras';
import pg from '@/routes/pg';

const props = defineProps<{
    grupo: { id: number; nome: string };
    data: string;
    ve_oracao: boolean;
    participantes: ParticipanteDoRelatorio[];
    temas: TemaDoRelatorio[];
    inicial: RelatorioGravado | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Relatório', href: '#' },
        ],
    },
});

function trocarData(data: string): void {
    if (data !== props.data) {
        router.get(pg.reunioes.lancar.url(props.grupo.id), { data });
    }
}
</script>

<template>
    <Head :title="`Relatório de ${grupo.nome}`" />

    <div class="flex max-w-3xl flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="grupo.nome"
            eyebrow="Relatório"
            :description="
                inicial
                    ? `Já existe relatório em ${formatarData(data)}. Salvar substitui o que está gravado.`
                    : 'Aqui vale qualquer data até hoje, sem o limite de dias do portal.'
            "
        />

        <RelatorioPgForm
            :key="data"
            :acao="pg.reunioes.store.url(grupo.id)"
            :data="data"
            :participantes="participantes"
            :temas="temas"
            :inicial="inicial"
            :esconder-sigilo="inicial !== null && !ve_oracao"
            :texto-do-botao="inicial ? 'Salvar correção' : 'Lançar relatório'"
            @trocar-data="trocarData"
        />
    </div>
</template>
