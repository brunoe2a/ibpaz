<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Ban,
    Check,
    CheckCheck,
    Clock,
    Paperclip,
    Plus,
    Wallet,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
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
import contasPagarRoutes from '@/routes/financeiro/contas-pagar';

type Opcao = { value: string; label: string };

type Conta = {
    id: number;
    descricao: string;
    fornecedor_nome: string | null;
    plano_nome: string | null;
    valor: string;
    vencimento: string;
    status: string;
    status_rotulo: string;
    congregacao_id: number;
    atrasada: boolean;
    recorrente: boolean;
    pode_aprovar: boolean;
    anexos: { id: number; nome_original: string }[];
};

const props = defineProps<{
    contas: {
        data: Conta[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { status: string; fornecedor_id: string; busca: string };
    estatisticas: {
        em_aberto: number;
        atrasadas: number;
        proximos_7_dias: number;
        aguardando_aprovacao: number;
    };
    opcoes: {
        fornecedores: Opcao[];
        planos: Opcao[];
        fundos: Opcao[];
        departamentos: Opcao[];
        contas: (Opcao & { congregacao_id: number })[];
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
            { title: 'Contas a pagar', href: '/financeiro/contas-pagar' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { confirmAction, toastError } = useSwal();

const { filtros, carregando } = useFiltrosListagem(
    contasPagarRoutes.index.url(),
    { ...props.filtros },
    { only: ['contas', 'filtros'] },
);

const tom: Record<string, string> = {
    aberta: 'warning',
    aprovada: 'info',
    paga: 'success',
    cancelada: 'neutral',
};

const hoje = new Date().toLocaleDateString('en-CA');

const modal = ref(false);
const form = useForm({
    congregacao_id: props.opcoes.congregacao_padrao,
    fornecedor_id: null as string | null,
    descricao: '',
    plano_conta_id: null as string | null,
    fundo_id: null as string | null,
    departamento_id: null as string | null,
    valor: 0,
    vencimento: hoje as string | null,
    parcelas: 1,
    recorrente: false,
});

function salvar(): void {
    form.post(contasPagarRoutes.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

function comErro(erros: Record<string, string>): void {
    toastError(Object.values(erros)[0]);
}

const emBaixa = ref<Conta | null>(null);
const formBaixa = useForm({
    conta_id: null as string | null,
    data_pagamento: hoje as string | null,
    forma: 'pix' as string | null,
    confirmar_fundo: false,
});

const contasDaBaixa = computed(() =>
    props.opcoes.contas.filter(
        (conta) => conta.congregacao_id === emBaixa.value?.congregacao_id,
    ),
);

function baixar(): void {
    if (!emBaixa.value) {
        return;
    }

    formBaixa.post(contasPagarRoutes.baixar.url(emBaixa.value.id), {
        preserveScroll: true,
        onError: async (erros) => {
            if (erros.confirmar_fundo) {
                const seguir = await confirmAction(
                    'Saída acima do saldo do fundo',
                    erros.confirmar_fundo,
                    'Pagar mesmo assim',
                );

                if (seguir) {
                    formBaixa.confirmar_fundo = true;
                    baixar();
                }

                return;
            }

            comErro(erros);
        },
        onSuccess: () => {
            emBaixa.value = null;
            formBaixa.reset();
        },
    });
}

function aprovar(conta: Conta): void {
    router.post(
        contasPagarRoutes.aprovar.url(conta.id),
        {},
        { preserveScroll: true, onError: comErro },
    );
}

const emCancelamento = ref<Conta | null>(null);
const formCancelar = useForm({ motivo: '' });

function cancelar(): void {
    if (emCancelamento.value) {
        formCancelar.post(
            contasPagarRoutes.cancelar.url(emCancelamento.value.id),
            {
                preserveScroll: true,
                onError: comErro,
                onSuccess: () => {
                    emCancelamento.value = null;
                    formCancelar.reset();
                },
            },
        );
    }
}

const emAnexos = ref<Conta | null>(null);

const anexosAbertos = computed(
    () =>
        props.contas.data.find((c) => c.id === emAnexos.value?.id)?.anexos ??
        [],
);

function anexar(evento: Event): void {
    const arquivo = (evento.target as HTMLInputElement).files?.[0];

    if (arquivo && emAnexos.value) {
        router.post(
            contasPagarRoutes.anexos.store.url(emAnexos.value.id),
            { arquivo },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: () => toastError('Envie PDF ou imagem de até 10 MB.'),
            },
        );
    }
}
</script>

<template>
    <Head title="Contas a pagar" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Contas a "
            title-accent="pagar"
            description="Da nota à baixa, com aprovação acima da alçada."
        >
            <template v-if="pode('financeiro.cadastrar')" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Nova conta
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Em aberto"
                :value="formatarMoeda(estatisticas.em_aberto)"
                :icon="Wallet"
                tone="primary"
            />
            <StatCard
                label="Atrasadas"
                :value="String(estatisticas.atrasadas)"
                :icon="AlertTriangle"
                :tone="estatisticas.atrasadas > 0 ? 'danger' : 'success'"
            />
            <StatCard
                label="Próximos 7 dias"
                :value="String(estatisticas.proximos_7_dias)"
                :icon="Clock"
                tone="warning"
            />
            <StatCard
                label="Aguardando aprovação"
                :value="String(estatisticas.aguardando_aprovacao)"
                :icon="CheckCheck"
                tone="info"
            />
        </div>

        <section class="adm-card flex flex-col gap-3 p-4 lg:flex-row">
            <input
                v-model="filtros.busca"
                type="search"
                placeholder="Buscar conta..."
                class="field-input flex-1"
            />
            <div class="lg:w-44">
                <SimpleSelect
                    :model-value="filtros.status"
                    :options="opcoes.status"
                    allow-empty
                    empty-label="Todos os status"
                    placeholder="Todos os status"
                    @update:model-value="filtros.status = $event ?? ''"
                />
            </div>
            <div class="lg:w-56">
                <SimpleSelect
                    :model-value="filtros.fornecedor_id"
                    :options="opcoes.fornecedores"
                    allow-empty
                    empty-label="Todos os fornecedores"
                    placeholder="Todos os fornecedores"
                    @update:model-value="filtros.fornecedor_id = $event ?? ''"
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
                            <th>Vencimento</th>
                            <th>Conta</th>
                            <th>Fornecedor</th>
                            <th class="text-right">Valor</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="conta in contas.data" :key="conta.id">
                            <td
                                :class="{
                                    'font-medium text-destructive':
                                        conta.atrasada,
                                }"
                            >
                                {{ formatarData(conta.vencimento) }}
                            </td>
                            <td>
                                {{ conta.descricao }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ conta.plano_nome }}
                                    <template v-if="conta.recorrente">
                                        · mensal
                                    </template>
                                </span>
                            </td>
                            <td>{{ conta.fornecedor_nome }}</td>
                            <td class="text-right font-medium tabular-nums">
                                {{ formatarMoeda(conta.valor) }}
                            </td>
                            <td>
                                <StatusTag :tone="tom[conta.status]">
                                    {{ conta.status_rotulo }}
                                </StatusTag>
                            </td>
                            <td>
                                <MenuDeAcoes>
                                    <ItemDeAcao
                                        v-if="
                                            conta.pode_aprovar &&
                                            pode('financeiro.aprovar')
                                        "
                                        :icone="CheckCheck"
                                        rotulo="Aprovar"
                                        @selecionar="aprovar(conta)"
                                    />
                                    <ItemDeAcao
                                        v-if="
                                            conta.status === 'aprovada' &&
                                            pode('financeiro.editar')
                                        "
                                        :icone="Check"
                                        rotulo="Dar baixa"
                                        @selecionar="emBaixa = conta"
                                    />
                                    <ItemDeAcao
                                        :icone="Paperclip"
                                        rotulo="Anexos"
                                        @selecionar="emAnexos = conta"
                                    />
                                    <ItemDeAcao
                                        v-if="
                                            ['aberta', 'aprovada'].includes(
                                                conta.status,
                                            ) && pode('financeiro.editar')
                                        "
                                        :icone="Ban"
                                        destrutivo
                                        rotulo="Cancelar"
                                        @selecionar="emCancelamento = conta"
                                    />
                                </MenuDeAcoes>
                            </td>
                        </tr>
                        <tr v-if="contas.data.length === 0">
                            <td
                                colspan="6"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma conta por aqui.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Paginacao
                :links="contas.links"
                :de="contas.from"
                :ate="contas.to"
                :total="contas.total"
            />
        </section>
    </div>

    <Modal
        :open="modal"
        title="Nova conta a pagar"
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
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.descricao"
                    label="Descrição"
                    :error="form.errors.descricao"
                />
            </div>
            <CampoSelect
                v-model="form.fornecedor_id"
                label="Fornecedor"
                :opcoes="opcoes.fornecedores"
                rotulo-vazio="Nenhum"
            />
            <CampoSelect
                v-model="form.plano_conta_id"
                label="Plano de contas"
                :opcoes="opcoes.planos"
                :error="form.errors.plano_conta_id"
            />
            <div>
                <label class="field-label">Valor total</label>
                <MoneyInput v-model="form.valor" :error="!!form.errors.valor" />
                <InputError :message="form.errors.valor" />
            </div>
            <CampoData
                v-model="form.vencimento"
                label="Vencimento"
                :error="form.errors.vencimento"
            />
            <div>
                <label class="field-label">Parcelas</label>
                <input
                    v-model.number="form.parcelas"
                    type="number"
                    min="1"
                    max="60"
                    class="field-input"
                />
                <InputError :message="form.errors.parcelas" />
            </div>
            <CampoSelect
                v-model="form.departamento_id"
                label="Departamento"
                :opcoes="opcoes.departamentos"
                rotulo-vazio="Nenhum"
                :error="form.errors.departamento_id"
            />
            <CampoSelect
                v-model="form.fundo_id"
                label="Fundo"
                :opcoes="opcoes.fundos"
                rotulo-vazio="Nenhum"
            />
            <CheckboxField
                v-if="form.parcelas === 1"
                v-model="form.recorrente"
                label="Repete todo mês"
                description="A próxima nasce quando esta for paga."
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                :disabled="form.processing"
            >
                Cadastrar
            </button>
        </form>
    </Modal>

    <Modal
        :open="emBaixa !== null"
        title="Dar baixa"
        :eyebrow="emBaixa?.descricao"
        @close="emBaixa = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="baixar">
            <CampoSelect
                v-model="formBaixa.conta_id"
                label="Pago pela conta"
                :opcoes="contasDaBaixa"
                :error="formBaixa.errors.conta_id"
            />
            <CampoData
                v-model="formBaixa.data_pagamento"
                label="Data do pagamento"
                :error="formBaixa.errors.data_pagamento"
            />
            <CampoSelect
                v-model="formBaixa.forma"
                label="Forma"
                :opcoes="opcoes.formas"
                :rotulo-vazio="null"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="formBaixa.processing"
            >
                Confirmar pagamento
            </button>
        </form>
    </Modal>

    <Modal
        :open="emCancelamento !== null"
        title="Cancelar conta"
        :eyebrow="emCancelamento?.descricao"
        @close="emCancelamento = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="cancelar">
            <CampoTexto
                v-model="formCancelar.motivo"
                label="Motivo"
                :error="formCancelar.errors.motivo"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-destructive px-4 py-2.5 text-sm font-medium text-white disabled:opacity-60"
                :disabled="formCancelar.processing"
            >
                Cancelar conta
            </button>
        </form>
    </Modal>

    <Modal
        :open="emAnexos !== null"
        title="Anexos"
        :eyebrow="emAnexos?.descricao"
        @close="emAnexos = null"
    >
        <div class="flex flex-col gap-3 text-sm">
            <a
                v-for="anexo in anexosAbertos"
                :key="anexo.id"
                :href="
                    contasPagarRoutes.anexos.baixar.url({
                        conta: emAnexos?.id ?? 0,
                        anexo: anexo.id,
                    })
                "
                class="break-all text-primary"
            >
                {{ anexo.nome_original }}
            </a>
            <p v-if="anexosAbertos.length === 0" class="text-muted-foreground">
                Nenhum anexo ainda.
            </p>
            <label
                v-if="pode('financeiro.cadastrar')"
                class="inline-flex cursor-pointer items-center gap-2 font-medium"
            >
                <Paperclip class="size-4" />
                Anexar nota ou comprovante
                <input
                    type="file"
                    accept=".pdf,image/*"
                    class="sr-only"
                    @change="anexar"
                />
            </label>
        </div>
    </Modal>
</template>
