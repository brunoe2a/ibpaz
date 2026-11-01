<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowDownCircle,
    ArrowLeftRight,
    ArrowUpCircle,
    Check,
    Plus,
    Scale,
    Trash2,
    Undo2,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import * as lancamentosRoutes from '@/routes/financeiro/lancamentos';
import * as transferenciasRoutes from '@/routes/financeiro/transferencias';

type Opcao = { value: string; label: string };
type OpcaoConta = Opcao & { congregacao_id: number };
type OpcaoPlano = Opcao & { tipo: string; automatica: boolean };

type Lancamento = {
    id: number;
    data_competencia: string;
    descricao: string;
    documento: string | null;
    tipo: string;
    valor: string;
    status: string;
    status_rotulo: string;
    conta_nome: string | null;
    plano_nome: string;
    fundo_nome: string | null;
    departamento_nome: string | null;
    pode_estornar: boolean;
    pode_baixar: boolean;
};

const props = defineProps<{
    lancamentos: {
        data: Lancamento[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        inicio: string;
        fim: string;
        conta_id: string;
        plano_conta_id: string;
        fundo_id: string;
        departamento_id: string;
        status: string;
    };
    totais: { entradas: number; saidas: number; saldo: number };
    opcoes: {
        contas: OpcaoConta[];
        planos: OpcaoPlano[];
        fundos: Opcao[];
        departamentos: Opcao[];
        formas: Opcao[];
        status: Opcao[];
        congregacoes: OpcaoCongregacao[];
        congregacao_padrao: number | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Lançamentos', href: '/financeiro/lancamentos' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { confirmAction, confirmDelete, toastError } = useSwal();

const { filtros, carregando } = useFiltrosListagem(
    lancamentosRoutes.index.url(),
    { ...props.filtros },
    { only: ['lancamentos', 'filtros', 'totais'] },
);

const tomDoStatus: Record<string, string> = {
    previsto: 'info',
    realizado: 'success',
    estornado: 'neutral',
};

const hoje = new Date().toLocaleDateString('en-CA');

const modal = ref(false);
const form = useForm({
    congregacao_id: props.opcoes.congregacao_padrao,
    conta_id: null as string | null,
    tipo: 'saida' as string | null,
    plano_conta_id: null as string | null,
    fundo_id: null as string | null,
    departamento_id: null as string | null,
    valor: 0,
    data_competencia: hoje as string | null,
    status: 'realizado' as string | null,
    forma: null as string | null,
    descricao: '',
    documento: null as string | null,
    confirmar_fundo: false,
});

const contasDoForm = computed(() =>
    props.opcoes.contas.filter(
        (conta) => conta.congregacao_id === form.congregacao_id,
    ),
);

const planosDoForm = computed(() =>
    props.opcoes.planos.filter(
        (plano) =>
            !plano.automatica &&
            plano.tipo === (form.tipo === 'entrada' ? 'receita' : 'despesa'),
    ),
);

watch(
    () => form.tipo,
    () => {
        form.plano_conta_id = null;
    },
);

function salvar(): void {
    form.post(lancamentosRoutes.store.url(), {
        preserveScroll: true,
        onError: async (erros) => {
            if (erros.confirmar_fundo) {
                const seguir = await confirmAction(
                    'Saída acima do saldo do fundo',
                    erros.confirmar_fundo,
                    'Registrar mesmo assim',
                );

                if (seguir) {
                    form.confirmar_fundo = true;
                    salvar();
                }

                return;
            }

            toastError('Confira os campos destacados.');
        },
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

const modalTransferencia = ref(false);
const transferencia = useForm({
    origem_id: null as string | null,
    destino_id: null as string | null,
    valor: 0,
    data_transferencia: hoje as string | null,
    descricao: null as string | null,
});

function transferir(): void {
    transferencia.post(transferenciasRoutes.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modalTransferencia.value = false;
            transferencia.reset();
        },
    });
}

async function estornar(lancamento: Lancamento): Promise<void> {
    const seguir = await confirmAction(
        'Estornar este lançamento?',
        'O sistema cria o lançamento contrário. Nada é apagado.',
        'Estornar',
    );

    if (seguir) {
        router.post(
            lancamentosRoutes.estornar.url(lancamento.id),
            {},
            {
                preserveScroll: true,
                onError: (erros) => toastError(Object.values(erros)[0]),
            },
        );
    }
}

function baixar(lancamento: Lancamento): void {
    router.post(
        lancamentosRoutes.baixar.url(lancamento.id),
        { data_pagamento: hoje },
        {
            preserveScroll: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
        },
    );
}

function remover(lancamento: Lancamento): void {
    void confirmDelete(
        `"${lancamento.descricao}" será removido.`,
        lancamentosRoutes.destroy.url(lancamento.id),
        { preserveState: true },
    );
}
</script>

<template>
    <Head title="Lançamentos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Lança"
            title-accent="mentos"
            description="Todo dinheiro que entrou, saiu ou está previsto."
        >
            <template v-if="pode('financeiro.cadastrar')" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                    @click="modalTransferencia = true"
                >
                    <ArrowLeftRight class="size-4" />
                    Transferência
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Novo lançamento
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard
                :icon="ArrowDownCircle"
                label="Entradas no filtro"
                :value="formatarMoeda(totais.entradas)"
                tone="success"
            />
            <StatCard
                :icon="ArrowUpCircle"
                label="Saídas no filtro"
                :value="formatarMoeda(totais.saidas)"
                tone="danger"
            />
            <StatCard
                :icon="Scale"
                label="Saldo do filtro"
                :value="formatarMoeda(totais.saldo)"
                tone="primary"
            />
        </div>

        <section class="adm-card grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="field-label">De</label>
                <input
                    v-model="filtros.inicio"
                    type="date"
                    class="field-input"
                />
            </div>
            <div>
                <label class="field-label">Até</label>
                <input v-model="filtros.fim" type="date" class="field-input" />
            </div>
            <div
                v-for="campo in [
                    {
                        chave: 'conta_id',
                        rotulo: 'Conta',
                        opcoes: opcoes.contas,
                    },
                    {
                        chave: 'plano_conta_id',
                        rotulo: 'Plano',
                        opcoes: opcoes.planos,
                    },
                    {
                        chave: 'fundo_id',
                        rotulo: 'Fundo',
                        opcoes: opcoes.fundos,
                    },
                    {
                        chave: 'departamento_id',
                        rotulo: 'Departamento',
                        opcoes: opcoes.departamentos,
                    },
                    {
                        chave: 'status',
                        rotulo: 'Status',
                        opcoes: opcoes.status,
                    },
                ] as const"
                :key="campo.chave"
            >
                <label class="field-label">{{ campo.rotulo }}</label>
                <SimpleSelect
                    :model-value="filtros[campo.chave]"
                    :options="[...campo.opcoes]"
                    allow-empty
                    empty-label="Todos"
                    placeholder="Todos"
                    @update:model-value="filtros[campo.chave] = $event ?? ''"
                />
            </div>
        </section>

        <section
            class="adm-card overflow-hidden"
            :class="{ 'opacity-60': carregando }"
        >
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Descrição</th>
                            <th>Conta</th>
                            <th>Plano</th>
                            <th class="text-right">Valor</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="lancamento in lancamentos.data"
                            :key="lancamento.id"
                        >
                            <td>
                                {{ formatarData(lancamento.data_competencia) }}
                            </td>
                            <td>
                                {{ lancamento.descricao }}
                                <span
                                    v-if="lancamento.fundo_nome"
                                    class="block text-xs text-muted-foreground"
                                >
                                    Fundo {{ lancamento.fundo_nome }}
                                </span>
                            </td>
                            <td>{{ lancamento.conta_nome }}</td>
                            <td>{{ lancamento.plano_nome }}</td>
                            <td
                                class="text-right font-medium tabular-nums"
                                :class="
                                    lancamento.tipo === 'entrada'
                                        ? 'text-success'
                                        : 'text-destructive'
                                "
                            >
                                {{ lancamento.tipo === 'entrada' ? '+' : '-' }}
                                {{ formatarMoeda(lancamento.valor) }}
                            </td>
                            <td>
                                <StatusTag
                                    :tone="tomDoStatus[lancamento.status]"
                                >
                                    {{ lancamento.status_rotulo }}
                                </StatusTag>
                            </td>
                            <td>
                                <MenuDeAcoes
                                    v-if="
                                        pode('financeiro.editar') &&
                                        (lancamento.pode_estornar ||
                                            lancamento.pode_baixar)
                                    "
                                >
                                    <ItemDeAcao
                                        v-if="lancamento.pode_baixar"
                                        :icone="Check"
                                        rotulo="Dar baixa"
                                        @selecionar="baixar(lancamento)"
                                    />
                                    <ItemDeAcao
                                        v-if="lancamento.pode_estornar"
                                        :icone="Undo2"
                                        rotulo="Estornar"
                                        @selecionar="estornar(lancamento)"
                                    />
                                    <ItemDeAcao
                                        v-if="
                                            lancamento.pode_baixar &&
                                            pode('financeiro.deletar')
                                        "
                                        :icone="Trash2"
                                        destrutivo
                                        rotulo="Remover"
                                        @selecionar="remover(lancamento)"
                                    />
                                </MenuDeAcoes>
                            </td>
                        </tr>
                        <tr v-if="lancamentos.data.length === 0">
                            <td
                                colspan="7"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum lançamento neste filtro.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Paginacao
                :links="lancamentos.links"
                :de="lancamentos.from"
                :ate="lancamentos.to"
                :total="lancamentos.total"
            />
        </section>
    </div>

    <Modal
        :open="modal"
        title="Novo lançamento"
        max-width="2xl"
        @close="modal = false"
    >
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="salvar">
            <div v-if="veTodasCongregacoes" class="sm:col-span-2">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="opcoes.congregacoes"
                />
            </div>
            <CampoSelect
                v-model="form.tipo"
                label="Tipo"
                :opcoes="[
                    { value: 'saida', label: 'Saída' },
                    { value: 'entrada', label: 'Entrada' },
                ]"
                :rotulo-vazio="null"
            />
            <CampoSelect
                v-model="form.conta_id"
                label="Conta"
                :opcoes="contasDoForm"
                :error="form.errors.conta_id"
            />
            <div class="sm:col-span-2">
                <CampoSelect
                    v-model="form.plano_conta_id"
                    label="Plano de contas"
                    :opcoes="planosDoForm"
                    :error="form.errors.plano_conta_id"
                />
            </div>
            <div>
                <label class="field-label">Valor</label>
                <MoneyInput v-model="form.valor" :error="!!form.errors.valor" />
                <InputError :message="form.errors.valor" />
            </div>
            <CampoData
                v-model="form.data_competencia"
                label="Competência"
                :error="form.errors.data_competencia"
            />
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.descricao"
                    label="Descrição"
                    :error="form.errors.descricao"
                />
            </div>
            <CampoSelect
                v-model="form.status"
                label="Situação"
                :opcoes="[
                    { value: 'realizado', label: 'Realizado' },
                    { value: 'previsto', label: 'Previsto' },
                ]"
                :rotulo-vazio="null"
            />
            <CampoSelect
                v-model="form.forma"
                label="Forma"
                :opcoes="opcoes.formas"
                rotulo-vazio="Não informada"
            />
            <CampoSelect
                v-model="form.fundo_id"
                label="Fundo"
                :opcoes="opcoes.fundos"
                rotulo-vazio="Nenhum"
            />
            <CampoSelect
                v-model="form.departamento_id"
                label="Departamento"
                :opcoes="opcoes.departamentos"
                rotulo-vazio="Nenhum"
                :error="form.errors.departamento_id"
            />
            <div class="sm:col-span-2">
                <CampoTexto v-model="form.documento" label="Documento" />
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                :disabled="form.processing"
            >
                Registrar
            </button>
        </form>
    </Modal>

    <Modal
        :open="modalTransferencia"
        title="Transferência entre contas"
        @close="modalTransferencia = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="transferir">
            <CampoSelect
                v-model="transferencia.origem_id"
                label="De"
                :opcoes="opcoes.contas"
                :error="transferencia.errors.origem_id"
            />
            <CampoSelect
                v-model="transferencia.destino_id"
                label="Para"
                :opcoes="opcoes.contas"
                :error="transferencia.errors.destino_id"
            />
            <div>
                <label class="field-label">Valor</label>
                <MoneyInput v-model="transferencia.valor" />
                <InputError :message="transferencia.errors.valor" />
            </div>
            <CampoData
                v-model="transferencia.data_transferencia"
                label="Data"
                :error="transferencia.errors.data_transferencia"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="transferencia.processing"
            >
                Transferir
            </button>
        </form>
    </Modal>
</template>
