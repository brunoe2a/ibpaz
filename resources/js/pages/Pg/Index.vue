<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    GitBranch,
    Plus,
    TrendingUp,
    UserPlus,
    UsersRound,
} from 'lucide-vue-next';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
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
        id: number;
        nome: string;
        regiao: string | null;
        lider: string | null;
        status: string;
    }[];
    regioes: Opcao[];
    publicos: Opcao[];
    membros: Opcao[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'PGs', href: '/pgs' }] },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const DIAS = [
    'Domingo',
    'Segunda',
    'Terça',
    'Quarta',
    'Quinta',
    'Sexta',
    'Sábado',
].map((label, i) => ({ value: String(i), label }));

const modal = ref(false);
const form = useForm({
    congregacao_id: props.congregacao_id,
    nome: '',
    regiao_id: null as string | null,
    publico: 'geral' as string | null,
    dia_semana: null as string | null,
    horario: null as string | null,
    endereco: null as string | null,
    bairro: null as string | null,
    cidade: null as string | null,
});

function salvar(): void {
    form.post(pg.store.url(), {
        onError: () => toastError('Confira os campos destacados.'),
    });
}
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
                <a
                    :href="pg.consolidado.url({ query: { congregacao_id } })"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Consolidado
                </a>
                <a
                    :href="pg.excel.url({ query: { congregacao_id } })"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Excel
                </a>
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

        <div v-if="veTodasCongregacoes" class="max-w-xs">
            <CongregacaoSelect
                :model-value="congregacao_id"
                :congregacoes="congregacoes"
                @update:model-value="
                    router.get(pg.index.url(), { congregacao_id: $event })
                "
            />
        </div>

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

        <section class="adm-card overflow-hidden">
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
                        <tr v-for="grupo in grupos" :key="grupo.id">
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
                        <tr v-if="grupos.length === 0">
                            <td
                                colspan="4"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum PG cadastrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <Modal :open="modal" title="Novo PG" max-width="2xl" @close="modal = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="salvar">
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.nome"
                    label="Nome"
                    :error="form.errors.nome"
                />
            </div>
            <CampoSelect
                v-model="form.regiao_id"
                label="Região"
                :opcoes="regioes"
                rotulo-vazio="Nenhuma"
            />
            <CampoSelect
                v-model="form.publico"
                label="Público"
                :opcoes="publicos"
                :rotulo-vazio="null"
            />
            <CampoSelect
                v-model="form.dia_semana"
                label="Dia"
                :opcoes="DIAS"
                rotulo-vazio="A definir"
            />
            <CampoTexto v-model="form.horario" label="Horário" type="time" />
            <div class="sm:col-span-2">
                <CampoTexto v-model="form.endereco" label="Endereço" />
            </div>
            <CampoTexto v-model="form.bairro" label="Bairro" />
            <CampoTexto v-model="form.cidade" label="Cidade" />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                :disabled="form.processing"
            >
                Criar
            </button>
        </form>
    </Modal>
</template>
