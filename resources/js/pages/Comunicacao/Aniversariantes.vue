<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { configuracoes } from '@/routes/comunicacao';

defineProps<{
    mes: string;
    ligado: boolean;
    membros: {
        id: number;
        nome: string;
        dia: number | null;
        situacao: string;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Aniversariantes', href: '/comunicacao/aniversariantes' },
        ],
    },
});

const { pode } = usePermissoes();
</script>

<template>
    <Head title="Aniversariantes" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Aniversariantes de "
            :title-accent="mes"
            description="Quem faz aniversário no mês e como está o parabéns por e-mail."
        />

        <p v-if="!ligado" class="adm-card p-4 text-sm">
            O parabéns por e-mail está desligado.
            <Link
                v-if="pode('comunicacao.editar')"
                :href="configuracoes.url()"
                class="font-medium text-primary"
            >
                Ligar nas configurações
            </Link>
        </p>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Dia</th>
                            <th>Nome</th>
                            <th>Parabéns</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="membro in membros" :key="membro.id">
                            <td>{{ membro.dia }}</td>
                            <td>{{ membro.nome }}</td>
                            <td>{{ membro.situacao }}</td>
                        </tr>
                        <tr v-if="membros.length === 0">
                            <td
                                colspan="3"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum aniversariante neste mês.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
