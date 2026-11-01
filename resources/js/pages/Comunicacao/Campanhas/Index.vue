<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import * as campanhasRoutes from '@/routes/campanhas';

defineProps<{
    campanhas: {
        data: {
            id: number;
            assunto: string;
            status_rotulo: string;
            status_tom: string;
            enviados_count: number;
            falhas_count: number;
            data: string | null;
        }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Campanhas', href: '/comunicacao/campanhas' }],
    },
});

const { pode } = usePermissoes();

function dataCurta(valor: string | null): string {
    return valor ? new Date(valor).toLocaleDateString('pt-BR') : '—';
}
</script>

<template>
    <Head title="Campanhas" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Campanhas de "
            title-accent="e-mail"
            description="Mensagens para a igreja toda ou para um grupo."
        >
            <template #actions>
                <Link
                    v-if="pode('comunicacao.cadastrar')"
                    :href="campanhasRoutes.create.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    <Plus class="size-4" />
                    Nova campanha
                </Link>
            </template>
        </PageHero>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Assunto</th>
                            <th>Situação</th>
                            <th>Enviados</th>
                            <th>Falhas</th>
                            <th>Data</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="campanha in campanhas.data"
                            :key="campanha.id"
                        >
                            <td>
                                <Link
                                    :href="
                                        campanhasRoutes.show.url(campanha.id)
                                    "
                                    class="font-medium hover:text-primary"
                                >
                                    {{ campanha.assunto }}
                                </Link>
                            </td>
                            <td>
                                <StatusTag :tone="campanha.status_tom">
                                    {{ campanha.status_rotulo }}
                                </StatusTag>
                            </td>
                            <td>{{ campanha.enviados_count }}</td>
                            <td>{{ campanha.falhas_count }}</td>
                            <td>{{ dataCurta(campanha.data) }}</td>
                        </tr>
                        <tr v-if="campanhas.data.length === 0">
                            <td
                                colspan="5"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma campanha ainda.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="border-t border-border p-4">
                <Paginacao
                    :links="campanhas.links"
                    :de="campanhas.from"
                    :ate="campanhas.to"
                    :total="campanhas.total"
                />
            </div>
        </section>
    </div>
</template>
