<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import {
    SearchableSelect,
    SimpleSelect,
} from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { formatarData } from '@/lib/mascaras';
import type { Opcao } from '@/lib/opcoes';
import pg from '@/routes/pg';

const props = defineProps<{
    reunioes: {
        data: {
            id: number;
            data: string;
            pg: string | null;
            regiao: string | null;
            lider: string | null;
            tema: string | null;
            realizada: boolean;
            total: number;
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
        tema_id: string;
        de: string;
        ate: string;
        realizada: string;
    };
    congregacoes: OpcaoCongregacao[];
    grupos: Opcao[];
    regioes: Opcao[];
    temas: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Relatórios', href: '/pgs/relatorios' },
        ],
    },
});

const { veTodasCongregacoes } = usePermissoes();
const { filtros, limpar } = useFiltrosListagem(pg.relatorios.index.url(), {
    ...props.filtros,
});
</script>

<template>
    <Head title="Relatórios dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Rela"
            title-accent="tórios"
            description="Tudo o que os líderes lançaram, em um lugar só."
        />

        <section class="adm-card overflow-hidden">
            <div
                class="grid gap-3 border-b border-[color:var(--border-soft)] p-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <div class="relative sm:col-span-2">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por PG ou tema..."
                        class="field-input pl-9"
                    />
                </div>
                <CongregacaoSelect
                    v-if="veTodasCongregacoes"
                    :model-value="Number(filtros.congregacao_id) || null"
                    :congregacoes="congregacoes"
                    @update:model-value="
                        filtros.congregacao_id = String($event ?? '')
                    "
                />
                <SearchableSelect
                    v-model="filtros.pequeno_grupo_id"
                    :options="grupos"
                    allow-empty
                    empty-label="Todos os PGs"
                    placeholder="Todos os PGs"
                />
                <SearchableSelect
                    v-model="filtros.regiao_id"
                    :options="regioes"
                    allow-empty
                    empty-label="Todas as regiões"
                    placeholder="Todas as regiões"
                />
                <SearchableSelect
                    v-model="filtros.tema_id"
                    :options="temas"
                    allow-empty
                    empty-label="Todos os temas"
                    placeholder="Todos os temas"
                />
                <SimpleSelect
                    v-model="filtros.realizada"
                    :options="[
                        { value: 'sim', label: 'Realizadas' },
                        { value: 'nao', label: 'Não realizadas' },
                    ]"
                    allow-empty
                    empty-label="Realizadas ou não"
                    placeholder="Realizadas ou não"
                />
                <CampoData v-model="filtros.de" label="De" />
                <CampoData v-model="filtros.ate" label="Até" />
                <button
                    type="button"
                    class="self-end rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="limpar"
                >
                    Limpar
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>PG</th>
                            <th>Região</th>
                            <th>Líder</th>
                            <th>Tema</th>
                            <th>Situação</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="reuniao in reunioes.data" :key="reuniao.id">
                            <td>
                                <Link
                                    :href="pg.relatorios.show.url(reuniao.id)"
                                    class="font-medium hover:text-primary"
                                >
                                    {{ formatarData(reuniao.data) }}
                                </Link>
                            </td>
                            <td>{{ reuniao.pg }}</td>
                            <td>{{ reuniao.regiao }}</td>
                            <td>{{ reuniao.lider }}</td>
                            <td>{{ reuniao.tema }}</td>
                            <td>
                                <StatusTag
                                    :tone="
                                        reuniao.realizada
                                            ? 'success'
                                            : 'warning'
                                    "
                                >
                                    {{
                                        reuniao.realizada
                                            ? 'Realizada'
                                            : 'Não realizada'
                                    }}
                                </StatusTag>
                            </td>
                            <td class="text-right">{{ reuniao.total }}</td>
                        </tr>
                        <tr v-if="reunioes.data.length === 0">
                            <td
                                colspan="7"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum relatório com esses filtros.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Paginacao
                :links="reunioes.links"
                :de="reunioes.from"
                :ate="reunioes.to"
                :total="reunioes.total"
            />
        </section>
    </div>
</template>
