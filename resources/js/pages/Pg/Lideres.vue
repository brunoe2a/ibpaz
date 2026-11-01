<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { formatarData } from '@/lib/mascaras';
import type { Opcao } from '@/lib/opcoes';
import pg from '@/routes/pg';

const props = defineProps<{
    lideres: {
        data: {
            id: number;
            nome: string | null;
            papel: string;
            pg: { id: number; nome: string } | null;
            regiao: string | null;
            inicio: string;
        }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        busca: string;
        congregacao_id: string;
        pequeno_grupo_id: string;
        regiao_id: string;
    };
    congregacoes: OpcaoCongregacao[];
    grupos: Opcao[];
    regioes: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Líderes', href: '/pgs/lideres' },
        ],
    },
});

const { veTodasCongregacoes } = usePermissoes();
const { filtros, limpar } = useFiltrosListagem(pg.lideres.index.url(), {
    ...props.filtros,
});
</script>

<template>
    <Head title="Líderes dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Lí"
            title-accent="deres"
            description="Quem lidera cada PG hoje: titulares, auxiliares e quem está em formação."
        />

        <section class="adm-card overflow-hidden">
            <div
                class="flex flex-col gap-3 border-b border-[color:var(--border-soft)] p-4 xl:flex-row xl:items-center"
            >
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por nome..."
                        class="field-input pl-9"
                    />
                </div>
                <div v-if="veTodasCongregacoes" class="xl:w-52">
                    <CongregacaoSelect
                        :model-value="Number(filtros.congregacao_id) || null"
                        :congregacoes="congregacoes"
                        @update:model-value="
                            filtros.congregacao_id = String($event ?? '')
                        "
                    />
                </div>
                <div class="xl:w-52">
                    <SearchableSelect
                        v-model="filtros.regiao_id"
                        :options="regioes"
                        allow-empty
                        empty-label="Todas as regiões"
                        placeholder="Todas as regiões"
                    />
                </div>
                <div class="xl:w-52">
                    <SearchableSelect
                        v-model="filtros.pequeno_grupo_id"
                        :options="grupos"
                        allow-empty
                        empty-label="Todos os PGs"
                        placeholder="Todos os PGs"
                    />
                </div>
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="limpar"
                >
                    Limpar
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Papel</th>
                            <th>PG</th>
                            <th>Região</th>
                            <th>Desde</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="lider in lideres.data" :key="lider.id">
                            <td class="font-medium">{{ lider.nome }}</td>
                            <td>{{ lider.papel }}</td>
                            <td>
                                <Link
                                    v-if="lider.pg"
                                    :href="pg.show.url(lider.pg.id)"
                                    class="hover:text-primary"
                                >
                                    {{ lider.pg.nome }}
                                </Link>
                            </td>
                            <td>{{ lider.regiao }}</td>
                            <td>{{ formatarData(lider.inicio) }}</td>
                        </tr>
                        <tr v-if="lideres.data.length === 0">
                            <td
                                colspan="5"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum líder com esses filtros.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Paginacao
                :links="lideres.links"
                :de="lideres.from"
                :ate="lideres.to"
                :total="lideres.total"
            />
        </section>
    </div>
</template>
