<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarMoeda } from '@/lib/mascaras';
import * as financeiro from '@/routes/financeiro';
import * as contasRoutes from '@/routes/financeiro/contas';

type Conta = {
    id: number;
    congregacao_id: number;
    congregacao_nome: string | null;
    nome: string;
    tipo: string;
    banco: string | null;
    agencia: string | null;
    numero: string | null;
    codigo_contabil: string | null;
    saldo_inicial: string;
    data_saldo_inicial: string;
    ativa: boolean;
    saldo: string;
};

type Opcao = { value: string; label: string };

const props = defineProps<{
    contas: Conta[];
    tipos: Opcao[];
    formas: Opcao[];
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
    configuracao: {
        data_inicio: string | null;
        alcada_aprovacao: string;
        contas_padrao: Record<string, Record<string, number | null>>;
    };
    pode_configurar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Contas', href: '/financeiro/contas' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const modal = ref(false);
const emEdicao = ref<Conta | null>(null);

const form = useForm({
    congregacao_id: props.congregacao_padrao,
    nome: '',
    tipo: 'banco' as string | null,
    banco: null as string | null,
    agencia: null as string | null,
    numero: null as string | null,
    codigo_contabil: null as string | null,
    saldo_inicial: 0 as number | string,
    data_saldo_inicial: new Date().toLocaleDateString('en-CA') as string | null,
    ativa: true,
});

function abrir(conta: Conta | null): void {
    emEdicao.value = conta;
    form.reset();
    form.clearErrors();

    if (conta) {
        form.congregacao_id = conta.congregacao_id;
        form.nome = conta.nome;
        form.tipo = conta.tipo;
        form.banco = conta.banco;
        form.agencia = conta.agencia;
        form.numero = conta.numero;
        form.codigo_contabil = conta.codigo_contabil;
        form.saldo_inicial = conta.saldo_inicial;
        form.data_saldo_inicial = conta.data_saldo_inicial;
        form.ativa = conta.ativa;
    }

    modal.value = true;
}

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
        },
    };

    if (emEdicao.value) {
        form.put(contasRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(contasRoutes.store.url(), opcoes);
    }
}

const config = useForm({
    data_inicio: props.configuracao.data_inicio,
    alcada_aprovacao: props.configuracao.alcada_aprovacao as string | number,
    contas_padrao: props.configuracao.contas_padrao,
});

function contasDe(congregacaoId: number): Opcao[] {
    return props.contas
        .filter((c) => c.congregacao_id === congregacaoId)
        .map((c) => ({ value: String(c.id), label: c.nome }));
}

function contaPadrao(congregacaoId: number, forma: string): string | null {
    const id = config.contas_padrao[congregacaoId]?.[forma];

    return id ? String(id) : null;
}

function definirPadrao(
    congregacaoId: number,
    forma: string,
    valor: string | null,
): void {
    config.contas_padrao = {
        ...config.contas_padrao,
        [congregacaoId]: {
            ...config.contas_padrao[congregacaoId],
            [forma]: valor ? Number(valor) : null,
        },
    };
}

function salvarConfig(): void {
    config.post(financeiro.configuracao.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <Head title="Contas financeiras" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Contas "
            title-accent="financeiras"
            description="Caixa, bancos e carteiras digitais de cada congregação."
        >
            <template v-if="pode('financeiro.cadastrar')" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Nova conta
                </button>
            </template>
        </PageHero>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Conta</th>
                            <th>Congregação</th>
                            <th class="text-right">Saldo</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="conta in contas"
                            :key="conta.id"
                            :class="{ 'opacity-50': !conta.ativa }"
                        >
                            <td class="font-medium">{{ conta.nome }}</td>
                            <td>{{ conta.congregacao_nome }}</td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(conta.saldo) }}
                            </td>
                            <td class="text-right">
                                <button
                                    v-if="pode('financeiro.editar')"
                                    type="button"
                                    aria-label="Editar conta"
                                    @click="abrir(conta)"
                                >
                                    <Pencil class="size-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="contas.length === 0">
                            <td
                                colspan="4"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Cadastre a primeira conta.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <form
            v-if="pode_configurar && pode('financeiro.editar')"
            class="adm-card flex flex-col gap-4 p-5"
            @submit.prevent="salvarConfig"
        >
            <div>
                <h2 class="adm-title text-sm">Início do financeiro</h2>
                <p class="text-[13px] text-muted-foreground">
                    O que aconteceu antes desta data já está no saldo inicial.
                    Só o que vier depois entra nos lançamentos, inclusive de
                    eventos.
                </p>
            </div>
            <div class="max-w-xs">
                <CampoData
                    v-model="config.data_inicio"
                    label="Data de início"
                    :error="config.errors.data_inicio"
                />
            </div>
            <div class="max-w-xs">
                <label class="field-label">Alçada de aprovação</label>
                <MoneyInput v-model="config.alcada_aprovacao" />
                <p class="mt-1 text-[12px] text-muted-foreground">
                    Acima disso, a conta a pagar precisa da aprovação de outra
                    pessoa.
                </p>
            </div>
            <div v-for="congregacao in congregacoes" :key="congregacao.id">
                <template v-if="contasDe(congregacao.id).length > 0">
                    <p class="adm-eyebrow mb-2">
                        Conta padrão, {{ congregacao.nome }}
                    </p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <CampoSelect
                            v-for="forma in formas"
                            :key="forma.value"
                            :model-value="
                                contaPadrao(congregacao.id, forma.value)
                            "
                            :label="forma.label"
                            :opcoes="contasDe(congregacao.id)"
                            rotulo-vazio="Primeira ativa"
                            @update:model-value="
                                definirPadrao(
                                    congregacao.id,
                                    forma.value,
                                    $event,
                                )
                            "
                        />
                    </div>
                </template>
            </div>
            <button
                type="submit"
                class="self-start rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="config.processing"
            >
                Salvar configuração
            </button>
        </form>
    </div>

    <Modal
        :open="modal"
        :title="emEdicao ? 'Editar conta' : 'Nova conta'"
        @close="modal = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div v-if="veTodasCongregacoes && !emEdicao">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                />
            </div>
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoSelect
                v-model="form.tipo"
                label="Tipo"
                :opcoes="tipos"
                :rotulo-vazio="null"
            />
            <CampoTexto v-model="form.banco" label="Banco" />
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto v-model="form.agencia" label="Agência" />
                <CampoTexto v-model="form.numero" label="Número" />
                <CampoTexto
                    v-model="form.codigo_contabil"
                    label="Código contábil"
                />
                <div>
                    <label class="field-label">Saldo inicial</label>
                    <MoneyInput v-model="form.saldo_inicial" allow-negative />
                </div>
                <CampoData
                    v-model="form.data_saldo_inicial"
                    label="Data do saldo"
                    :error="form.errors.data_saldo_inicial"
                />
            </div>
            <CheckboxField v-model="form.ativa" label="Conta ativa" />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>
</template>
