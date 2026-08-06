<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CalendarRange,
    Plus,
    Search,
    TrendingUp,
    UsersRound,
    Wallet,
} from 'lucide-vue-next';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as eventosRoutes from '@/routes/eventos';

type EventoDaLista = {
    id: number;
    nome: string;
    local: string | null;
    departamento_nome: string | null;
    congregacao_nome: string | null;
    data_inicio: string;
    data_fim: string;
    status: string;
    status_rotulo: string;
    status_tom: string;
    valor_inscricao: string;
    vagas: number | null;
    inscritos_count: number;
    saldo: number;
};

const props = defineProps<{
    eventos: EventoDaLista[];
    filtros: {
        busca: string;
        congregacao_id: string;
        status: string;
        ano: string;
    };
    congregacoes: OpcaoCongregacao[];
    departamentos: { value: string; label: string }[];
    opcoes: { status: { value: string; label: string }[] };
    estatisticas: {
        eventos_no_ano: number;
        inscritos_no_ano: number;
        receita: number;
        saldo: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Eventos', href: '/eventos' }],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    eventosRoutes.index.url(),
    { ...props.filtros },
    { only: ['eventos', 'filtros', 'estatisticas'] },
);

function definirCongregacao(valor: number | null): void {
    filtros.congregacao_id = valor === null ? '' : String(valor);
}

function moeda(valor: number | string): string {
    return Number(valor).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });
}

// ------------------------------------------------------------ Novo evento
const modalAberto = ref(false);

const form = useForm({
    congregacao_id: null as number | null,
    nome: '',
    data_inicio: '',
    data_fim: '',
    local: null as string | null,
    departamento_id: null as string | null,
    descricao: null as string | null,
    status: 'planejamento',
    valor_inscricao: 0 as number | string,
    vagas: null as number | string | null,
});

function abrirNovo(): void {
    form.reset();
    form.clearErrors();
    form.status = 'planejamento';
    form.valor_inscricao = 0;
    form.data_inicio = new Date().toISOString().slice(0, 10);
    form.data_fim = new Date().toISOString().slice(0, 10);
    modalAberto.value = true;
}

function salvar(): void {
    form.post(eventosRoutes.store.url(), {
        onSuccess: () => {
            modalAberto.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

function abrirEvento(id: number): void {
    router.visit(eventosRoutes.show.url(id));
}
</script>

<template>
    <Head title="Eventos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Eventos da "
            title-accent="igreja"
            description="Inscrições, presença, financeiro, cardápio, compras, cantina e equipes — cada evento com o seu próprio balanço."
        >
            <template #actions>
                <button
                    v-if="pode('eventos.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirNovo"
                >
                    <Plus class="size-4" />
                    Novo evento
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Eventos no ano"
                :value="String(estatisticas.eventos_no_ano)"
                :icon="CalendarRange"
                tone="primary"
            />
            <StatCard
                label="Inscritos no ano"
                :value="String(estatisticas.inscritos_no_ano)"
                :icon="UsersRound"
                tone="info"
            />
            <StatCard
                label="Receita"
                :value="moeda(estatisticas.receita)"
                :icon="TrendingUp"
                tone="success"
            />
            <StatCard
                label="Saldo"
                :value="moeda(estatisticas.saldo)"
                :icon="Wallet"
                :tone="estatisticas.saldo >= 0 ? 'success' : 'danger'"
                footer="Entradas menos saídas de todos os eventos"
            />
        </div>

        <!-- Filtros -->
        <section
            class="adm-card flex flex-col gap-3 p-4 xl:flex-row xl:items-center"
        >
            <div class="relative flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="filtros.busca"
                    type="search"
                    placeholder="Buscar evento pelo nome..."
                    class="field-input pl-9"
                />
            </div>

            <input
                v-model="filtros.ano"
                type="number"
                min="2000"
                max="2100"
                class="field-input xl:w-28"
                placeholder="Ano"
            />

            <div class="xl:w-48">
                <SimpleSelect
                    v-model="filtros.status"
                    :options="[...opcoes.status]"
                    allow-empty
                    empty-label="Todos os status"
                    placeholder="Todos os status"
                />
            </div>

            <div class="xl:w-52">
                <CongregacaoSelect
                    :model-value="
                        filtros.congregacao_id === ''
                            ? null
                            : Number(filtros.congregacao_id)
                    "
                    :congregacoes="congregacoes"
                    permitir-todas
                    :somente-ativas="false"
                    @update:model-value="definirCongregacao"
                />
            </div>

            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="limpar"
            >
                Limpar
            </button>
        </section>

        <!-- Lista -->
        <div v-if="eventos.length === 0" class="adm-card p-14 text-center">
            <CalendarRange
                class="mx-auto mb-3 size-8 text-muted-foreground/40"
            />
            <p class="font-medium">Nenhum evento encontrado</p>
            <p class="mt-1 text-[13px] text-muted-foreground">
                Ajuste a busca ou os filtros para ver outros resultados.
            </p>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <button
                v-for="evento in eventos"
                :key="evento.id"
                type="button"
                class="adm-card flex flex-col gap-3 p-5 text-left transition-[transform,box-shadow] hover:-translate-y-0.5 hover:shadow-lg"
                @click="abrirEvento(evento.id)"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 flex-col">
                        <span class="adm-title truncate text-sm">
                            {{ evento.nome }}
                        </span>
                        <span class="text-[12px] text-muted-foreground">
                            {{ formatarData(evento.data_inicio) }}
                            <template
                                v-if="evento.data_fim !== evento.data_inicio"
                            >
                                – {{ formatarData(evento.data_fim) }}
                            </template>
                        </span>
                    </div>
                    <StatusTag :tone="evento.status_tom">
                        {{ evento.status_rotulo }}
                    </StatusTag>
                </div>

                <p
                    v-if="evento.local || evento.departamento_nome"
                    class="text-[12.5px] text-muted-foreground"
                >
                    {{ evento.local ?? '' }}
                    <template v-if="evento.local && evento.departamento_nome">
                        ·
                    </template>
                    {{ evento.departamento_nome ?? '' }}
                </p>

                <div
                    class="mt-auto flex items-center justify-between gap-3 border-t border-dashed border-[color:var(--border-soft)] pt-3 text-[12.5px]"
                >
                    <span
                        class="inline-flex items-center gap-1.5 text-muted-foreground"
                    >
                        <UsersRound class="size-3.5" />
                        {{ evento.inscritos_count }}
                        <template v-if="evento.vagas"
                            >/ {{ evento.vagas }}</template
                        >
                    </span>
                    <span
                        class="font-medium"
                        :class="
                            evento.saldo >= 0
                                ? 'text-success'
                                : 'text-destructive'
                        "
                    >
                        {{ moeda(evento.saldo) }}
                    </span>
                </div>
            </button>
        </div>

        <p
            v-if="carregando"
            class="text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
        >
            Carregando...
        </p>
    </div>

    <Modal
        :open="modalAberto"
        title="Novo evento"
        eyebrow="Agenda da igreja"
        max-width="2xl"
        @close="modalAberto = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome do evento"
                placeholder="Congresso de Jovens 2026"
                :error="form.errors.nome"
            />

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="field-label">Congregação</label>
                    <CongregacaoSelect
                        v-model="form.congregacao_id"
                        :congregacoes="congregacoes"
                        class="mt-1"
                    />
                    <InputError :message="form.errors.congregacao_id" />
                </div>
                <div>
                    <label class="field-label" for="evento-inicio"
                        >Início</label
                    >
                    <input
                        id="evento-inicio"
                        v-model="form.data_inicio"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.data_inicio" />
                </div>
                <div>
                    <label class="field-label" for="evento-fim">Término</label>
                    <input
                        id="evento-fim"
                        v-model="form.data_fim"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.data_fim" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="form.local"
                    label="Local"
                    :error="form.errors.local"
                />
                <CampoSelect
                    v-model="form.departamento_id"
                    label="Departamento promotor"
                    :opcoes="departamentos"
                    rotulo-vazio="Nenhum"
                    :error="form.errors.departamento_id"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <CampoSelect
                    v-model="form.status"
                    label="Situação"
                    :opcoes="opcoes.status"
                    :rotulo-vazio="null"
                    :error="form.errors.status"
                />
                <div>
                    <label class="field-label" for="evento-valor">
                        Valor da inscrição
                    </label>
                    <input
                        id="evento-valor"
                        v-model="form.valor_inscricao"
                        type="number"
                        step="0.01"
                        min="0"
                        class="field-input mt-1"
                    />
                    <p class="mt-1 text-[11.5px] text-muted-foreground">
                        0 = evento gratuito.
                    </p>
                    <InputError :message="form.errors.valor_inscricao" />
                </div>
                <div>
                    <label class="field-label" for="evento-vagas">Vagas</label>
                    <input
                        id="evento-vagas"
                        v-model="form.vagas"
                        type="number"
                        min="1"
                        class="field-input mt-1"
                        placeholder="Sem limite"
                    />
                    <InputError :message="form.errors.vagas" />
                </div>
            </div>

            <CampoArea
                v-model="form.descricao"
                label="Descrição"
                :error="form.errors.descricao"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalAberto = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="form.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvar"
            >
                {{ form.processing ? 'Criando...' : 'Criar evento' }}
            </button>
        </template>
    </Modal>
</template>
