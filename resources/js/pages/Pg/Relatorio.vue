<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { formatarData } from '@/lib/mascaras';
import pg from '@/routes/pg';

defineProps<{
    grupo: {
        id: number;
        nome: string;
        regiao: string | null;
        lider: string | null;
    };
    reuniao: {
        id: number;
        data: string;
        realizada: boolean;
        motivo: string | null;
        tema: string | null;
        crentes_maiores_12: number;
        crentes_menores_12: number;
        nao_crentes_maiores_12: number;
        nao_crentes_menores_12: number;
        total: number;
        obs_licao: string | null;
        obs_presenca: string | null;
        pedidos_oracao: string | null;
        presentes: string[];
    };
    ve_oracao: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Relatórios', href: '/pgs/relatorios' },
            { title: 'Relatório', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
</script>

<template>
    <Head :title="`Relatório de ${grupo.nome}`" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="grupo.nome"
            eyebrow="Relatório"
            :description="`${formatarData(reuniao.data)}${grupo.regiao ? ` · ${grupo.regiao}` : ''}`"
        >
            <template #actions>
                <StatusTag :tone="reuniao.realizada ? 'success' : 'warning'">
                    {{ reuniao.realizada ? 'Realizada' : 'Não realizada' }}
                </StatusTag>
                <Link
                    v-if="pode('pequenos-grupos.cadastrar')"
                    :href="
                        pg.reunioes.lancar.url(grupo.id, {
                            query: { data: reuniao.data },
                        })
                    "
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Corrigir
                </Link>
                <a
                    :href="
                        pg.reunioes.pdf.url({
                            grupo: grupo.id,
                            reuniao: reuniao.id,
                        })
                    "
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    PDF
                </a>
            </template>
        </PageHero>

        <section class="adm-card flex flex-col gap-2 p-5 text-sm">
            <p>Líder: {{ grupo.lider ?? 'Não informado' }}</p>
            <p v-if="reuniao.realizada">
                Tema: {{ reuniao.tema ?? 'Não informado' }}
            </p>
            <p v-else>Motivo: {{ reuniao.motivo }}</p>
        </section>

        <section v-if="reuniao.realizada" class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Crentes +12</th>
                        <th>Crentes -12</th>
                        <th>Não crentes +12</th>
                        <th>Não crentes -12</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ reuniao.crentes_maiores_12 }}</td>
                        <td>{{ reuniao.crentes_menores_12 }}</td>
                        <td>{{ reuniao.nao_crentes_maiores_12 }}</td>
                        <td>{{ reuniao.nao_crentes_menores_12 }}</td>
                        <td class="font-semibold">{{ reuniao.total }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section
            v-if="reuniao.obs_licao"
            class="adm-card p-5 text-sm whitespace-pre-line"
        >
            <h2 class="adm-title mb-2 text-sm">Impressões da lição</h2>
            {{ reuniao.obs_licao }}
        </section>

        <template v-if="ve_oracao">
            <section
                v-if="reuniao.presentes.length > 0"
                class="adm-card p-5 text-sm"
            >
                <h2 class="adm-title mb-2 text-sm">
                    Presentes ({{ reuniao.presentes.length }})
                </h2>
                <p v-for="(nome, i) in reuniao.presentes" :key="i">
                    {{ nome }}
                </p>
            </section>
            <section
                v-if="reuniao.obs_presenca"
                class="adm-card p-5 text-sm whitespace-pre-line"
            >
                <h2 class="adm-title mb-2 text-sm">
                    Observações sobre a presença
                </h2>
                {{ reuniao.obs_presenca }}
            </section>
            <section
                v-if="reuniao.pedidos_oracao"
                class="adm-card p-5 text-sm whitespace-pre-line"
            >
                <h2 class="adm-title mb-2 text-sm">Pedidos de oração</h2>
                {{ reuniao.pedidos_oracao }}
            </section>
        </template>
        <p v-else class="text-[13px] text-muted-foreground">
            A lista de presença, as observações de presença e os pedidos de
            oração ficam com o líder, o supervisor e quem administra os PGs.
        </p>
    </div>
</template>
