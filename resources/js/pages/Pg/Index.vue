<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    GitBranch,
    Plus,
    Search,
    TrendingUp,
    UserPlus,
    UsersRound,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import PgFormModal from '@/components/pg/PgFormModal.vue';
import StatCard from '@/components/StatCard.vue';
import {
    SearchableSelect,
    SimpleSelect,
} from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { hojeIso } from '@/lib/datas';
import { formatarData } from '@/lib/mascaras';
import pg from '@/routes/pg';

type Opcao = { value: string; label: string };

const props = defineProps<{
    congregacao_id: number | null;
    congregacoes: OpcaoCongregacao[];
    painel: {
        pgs_ativos: number;
        participantes: number;
        media_por_reuniao: number;
        nao_crentes: number;
        multiplicacoes: number;
        pendentes: number;
    };
    pendentes: { id: number; nome: string; data: string }[];
    grupos: {
        data: {
            id: number;
            nome: string;
            regiao: string | null;
            lider: string | null;
            status: string;
        }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        busca: string;
        congregacao_id: string;
        regiao_id: string;
        rede_id: string;
        status: string;
    };
    situacoes: Opcao[];
    redes: Opcao[];
    regioes: Opcao[];
    publicos: Opcao[];
    membros: Opcao[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'PGs', href: '/pgs' }] },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const modal = ref(false);

const { filtros, limpar } = useFiltrosListagem(pg.index.url(), {
    ...props.filtros,
});

const de = ref(`${hojeIso().slice(0, 8)}01`);
const ate = ref(hojeIso());
const periodoInvalido = computed(() => de.value > ate.value);

// Excel e consolidado saem com o que está filtrado na tela, mais o período.
const filtrosDaExportacao = computed(() => ({
    congregacao_id: props.congregacao_id,
    regiao_id: filtros.regiao_id || undefined,
    rede_id: filtros.rede_id || undefined,
    de: de.value,
    ate: ate.value,
}));
</script>

<template>
    <Head title="PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Pequenos "
            title-accent="grupos"
            description="Os PGs da igreja, seus líderes e relatórios."
        >
            <template #actions>
                <button
                    v-if="pode('pequenos-grupos.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Novo PG
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <StatCard
                label="PGs ativos"
                :value="String(painel.pgs_ativos)"
                :icon="UsersRound"
                tone="primary"
            />
            <StatCard
                label="Participantes"
                :value="String(painel.participantes)"
                :icon="UserPlus"
                tone="info"
            />
            <StatCard
                label="Média por reunião"
                :value="String(painel.media_por_reuniao)"
                :icon="TrendingUp"
                tone="success"
            />
            <StatCard
                label="Não crentes no ano"
                :value="String(painel.nao_crentes)"
                :icon="TrendingUp"
                tone="info"
            />
            <StatCard
                label="Multiplicações no ano"
                :value="String(painel.multiplicacoes)"
                :icon="GitBranch"
                tone="success"
            />
            <StatCard
                label="Relatórios pendentes"
                :value="String(painel.pendentes)"
                :icon="AlertTriangle"
                :tone="painel.pendentes > 0 ? 'warning' : 'success'"
            />
        </div>

        <section v-if="pendentes.length > 0" class="adm-card p-5 text-sm">
            <h2 class="adm-title mb-2 text-sm">Relatórios pendentes</h2>
            <p v-for="item in pendentes" :key="item.id">
                {{ item.nome }} · {{ formatarData(item.data) }}
            </p>
        </section>

        <section class="adm-card grid gap-3 p-5 sm:grid-cols-4">
            <CampoData v-model="de" label="De" />
            <CampoData
                v-model="ate"
                label="Até"
                :error="
                    periodoInvalido
                        ? 'A data final vem antes da inicial.'
                        : undefined
                "
            />
            <a
                v-if="!periodoInvalido"
                :href="pg.consolidado.url({ query: filtrosDaExportacao })"
                class="self-end rounded-[10px] border border-border px-4 py-2.5 text-center text-sm font-medium"
            >
                Consolidado em PDF
            </a>
            <a
                v-if="!periodoInvalido"
                :href="pg.excel.url({ query: filtrosDaExportacao })"
                class="self-end rounded-[10px] border border-border px-4 py-2.5 text-center text-sm font-medium"
            >
                Excel
            </a>
        </section>

        <section class="adm-card overflow-hidden">
            <div
                class="grid gap-3 border-b border-[color:var(--border-soft)] p-4 sm:grid-cols-2 xl:grid-cols-6"
            >
                <div class="relative sm:col-span-2">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por PG ou líder..."
                        class="field-input pl-9"
                    />
                </div>
                <CongregacaoSelect
                    v-if="veTodasCongregacoes"
                    :model-value="congregacao_id"
                    :congregacoes="congregacoes"
                    @update:model-value="
                        filtros.congregacao_id = String($event ?? '')
                    "
                />
                <SearchableSelect
                    v-model="filtros.rede_id"
                    :options="redes"
                    allow-empty
                    empty-label="Todas as redes"
                    placeholder="Todas as redes"
                />
                <SearchableSelect
                    v-model="filtros.regiao_id"
                    :options="regioes"
                    allow-empty
                    empty-label="Todas as regiões"
                    placeholder="Todas as regiões"
                />
                <SimpleSelect
                    v-model="filtros.status"
                    :options="situacoes"
                    allow-empty
                    empty-label="Todas as situações"
                    placeholder="Todas as situações"
                />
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
                            <th>PG</th>
                            <th>Região</th>
                            <th>Líder</th>
                            <th>Situação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="grupo in grupos.data" :key="grupo.id">
                            <td>
                                <Link
                                    :href="pg.show.url(grupo.id)"
                                    class="font-medium hover:text-primary"
                                >
                                    {{ grupo.nome }}
                                </Link>
                            </td>
                            <td>{{ grupo.regiao }}</td>
                            <td>{{ grupo.lider }}</td>
                            <td>{{ grupo.status }}</td>
                        </tr>
                        <tr v-if="grupos.data.length === 0">
                            <td
                                colspan="4"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum PG com esses filtros.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Paginacao
                :links="grupos.links"
                :de="grupos.from"
                :ate="grupos.to"
                :total="grupos.total"
            />
        </section>
    </div>

    <PgFormModal
        :open="modal"
        :congregacao-id="congregacao_id"
        :regioes="regioes"
        :publicos="publicos"
        @close="modal = false"
    />
</template>
