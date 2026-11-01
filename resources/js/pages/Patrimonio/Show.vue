<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    HandHelping,
    Paperclip,
    Pencil,
    Tag,
    Trash2,
    Wrench,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import BemFormModal from '@/components/patrimonio/BemFormModal.vue';
import type { OpcoesDoBem } from '@/components/patrimonio/BemFormModal.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import manutencao from '@/routes/manutencao';
import patrimonio from '@/routes/patrimonio';

type Opcao = { value: string; label: string };

const props = defineProps<{
    bem: {
        id: number;
        plaqueta: string;
        nome: string;
        descricao: string | null;
        marca: string | null;
        modelo: string | null;
        numero_serie: string | null;
        status: string;
        status_rotulo: string;
        doador: string | null;
        documento: string | null;
        congregacao_id: number;
        categoria_id: number | null;
        departamento_id: number | null;
        responsavel_membro_id: number | null;
        fornecedor_id: number | null;
        forma_aquisicao: string;
        motivo_baixa: string | null;
        lancamento_baixa_id: number | null;
        categoria: string | null;
        setor: string | null;
        congregacao: string | null;
        departamento: string | null;
        responsavel: string | null;
        fornecedor: string | null;
        data_aquisicao: string | null;
        garantia_ate: string | null;
        previsao_devolucao: string | null;
        baixa_pendente: boolean;
        baixa_pedida_por_mim: boolean;
        valor_aquisicao: string | null;
        valor_atual: string | null;
        valor_baixa: string | null;
        custo_manutencao: string | null;
    };
    fotos: { id: number; url: string | null }[];
    documentos: { id: number; nome: string }[];
    movimentos: {
        id: number;
        tipo: string;
        data: string;
        destino: string | null;
        observacao: string | null;
        autor: string | null;
    }[];
    chamados: {
        id: number;
        titulo: string;
        status: string;
        data: string;
        custo: string | null;
    }[];
    ver_valor: boolean;
    opcoes: (OpcoesDoBem & { motivos: Opcao[] }) | null;
    contas: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patrimônio', href: '/patrimonio' },
            { title: 'Ficha', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmAction, confirmDelete, toastError } = useSwal();
const emUso = computed(() => props.bem.status !== 'baixado');
const modalEdicao = ref(false);
const aberto = ref<'transferir' | 'emprestar' | 'baixar' | 'venda' | null>(
    null,
);

const transferencia = useForm({
    congregacao_id: props.bem.congregacao_id.toString() as string | null,
    setor_id: null as string | null,
    observacao: '',
});
const emprestimo = useForm({
    membro_id: null as string | null,
    pessoa: '',
    previsao_devolucao: '',
});
const baixa = useForm({
    motivo: props.bem.motivo_baixa as string | null,
    valor: Number(props.bem.valor_baixa ?? 0),
});
const venda = useForm({ conta_id: null as string | null });

const setoresDoDestino = computed(() =>
    (props.opcoes?.setores ?? []).filter(
        (setor) =>
            String(setor.congregacao_id) === transferencia.congregacao_id,
    ),
);

const opcoesDeEnvio = {
    preserveScroll: true,
    onError: () => toastError('Confira os campos destacados.'),
    onSuccess: () => {
        aberto.value = null;
    },
};

async function acao(url: string, titulo: string): Promise<void> {
    if (await confirmAction(titulo, '', 'Confirmar')) {
        router.post(url, {}, { preserveScroll: true });
    }
}

function anexar(evento: Event, tipo: string): void {
    const arquivo = (evento.target as HTMLInputElement).files?.[0];

    if (arquivo) {
        router.post(
            patrimonio.anexos.url(props.bem.id),
            { tipo, arquivo },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: () => toastError('Arquivo inválido ou grande demais.'),
            },
        );
    }
}
</script>

<template>
    <Head :title="bem.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero :title="bem.nome" :eyebrow="bem.plaqueta">
            <template #actions>
                <StatusTag tone="info">{{ bem.status_rotulo }}</StatusTag>
                <a
                    v-if="pode('patrimonio.editar')"
                    :href="
                        patrimonio.etiquetas.url({
                            query: { 'ids[]': bem.id },
                        })
                    "
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                >
                    <Tag class="size-4" />
                    Etiqueta
                </a>
                <button
                    v-if="pode('patrimonio.editar') && opcoes"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="modalEdicao = true"
                >
                    <Pencil class="size-4" />
                    Editar bem
                </button>
            </template>
        </PageHero>

        <p v-if="bem.baixa_pendente" class="adm-card p-4 text-sm text-warning">
            Baixa pedida, aguardando a aprovação de outra pessoa.
        </p>

        <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
            <div class="flex flex-col gap-6">
                <section
                    v-if="fotos.length > 0"
                    class="adm-card grid grid-cols-2 gap-2 p-4 sm:grid-cols-4"
                >
                    <img
                        v-for="foto in fotos"
                        :key="foto.id"
                        :src="foto.url ?? ''"
                        alt=""
                        class="aspect-square w-full rounded-[10px] object-cover"
                    />
                </section>

                <section class="adm-card p-5">
                    <p class="adm-eyebrow mb-3">Linha do tempo</p>
                    <ol class="flex flex-col gap-3">
                        <li
                            v-for="item in movimentos"
                            :key="item.id"
                            class="border-l-2 border-border pl-4 text-sm"
                        >
                            <p class="font-medium">
                                {{ item.tipo }}
                                <template v-if="item.destino">
                                    para {{ item.destino }}
                                </template>
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatarData(item.data) }},
                                {{ item.autor ?? 'sistema' }}
                            </p>
                            <p v-if="item.observacao">{{ item.observacao }}</p>
                        </li>
                        <li
                            v-if="movimentos.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            Nenhum movimento ainda.
                        </li>
                    </ol>
                </section>

                <section class="adm-card p-5">
                    <p class="adm-eyebrow mb-3">
                        Chamados
                        <template v-if="bem.custo_manutencao !== null">
                            · custo acumulado
                            {{ formatarMoeda(bem.custo_manutencao) }}
                        </template>
                    </p>
                    <Link
                        v-for="chamado in chamados"
                        :key="chamado.id"
                        :href="manutencao.show.url(chamado.id)"
                        class="flex justify-between gap-2 py-1 text-sm text-primary"
                    >
                        <span>{{ chamado.titulo }}</span>
                        <span class="text-muted-foreground">
                            {{ chamado.status }}
                        </span>
                    </Link>
                    <p
                        v-if="chamados.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nenhum chamado.
                    </p>
                </section>
            </div>

            <section
                class="adm-card flex flex-col gap-4 self-start p-5 text-sm"
            >
                <dl class="flex flex-col gap-3">
                    <div>
                        <dt class="adm-eyebrow">Categoria</dt>
                        <dd>{{ bem.categoria }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Congregação</dt>
                        <dd>{{ bem.congregacao }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Setor</dt>
                        <dd>{{ bem.setor ?? '—' }}</dd>
                    </div>
                    <div v-if="bem.departamento">
                        <dt class="adm-eyebrow">Departamento</dt>
                        <dd>{{ bem.departamento }}</dd>
                    </div>
                    <div v-if="bem.responsavel">
                        <dt class="adm-eyebrow">Responsável</dt>
                        <dd>{{ bem.responsavel }}</dd>
                    </div>
                    <div v-if="bem.marca || bem.modelo">
                        <dt class="adm-eyebrow">Marca e modelo</dt>
                        <dd>{{ bem.marca }} {{ bem.modelo }}</dd>
                    </div>
                    <div v-if="bem.doador">
                        <dt class="adm-eyebrow">Doador</dt>
                        <dd>{{ bem.doador }}</dd>
                    </div>
                    <div v-if="bem.fornecedor">
                        <dt class="adm-eyebrow">Fornecedor</dt>
                        <dd>{{ bem.fornecedor }}</dd>
                    </div>
                    <div v-if="bem.garantia_ate">
                        <dt class="adm-eyebrow">Garantia até</dt>
                        <dd>{{ formatarData(bem.garantia_ate) }}</dd>
                    </div>
                    <div v-if="ver_valor">
                        <dt class="adm-eyebrow">Valor de aquisição</dt>
                        <dd>{{ formatarMoeda(bem.valor_aquisicao) }}</dd>
                    </div>
                    <div v-if="ver_valor">
                        <dt class="adm-eyebrow">Valor depreciado</dt>
                        <dd>{{ formatarMoeda(bem.valor_atual) }}</dd>
                    </div>
                </dl>

                <div class="border-t border-border pt-4">
                    <p class="adm-eyebrow mb-2">Documentos</p>
                    <a
                        v-for="documento in documentos"
                        :key="documento.id"
                        :href="
                            patrimonio.documentos.baixar.url({
                                bem: bem.id,
                                documento: documento.id,
                            })
                        "
                        class="block break-all text-primary"
                    >
                        {{ documento.nome }}
                    </a>
                    <template v-if="pode('patrimonio.editar')">
                        <label
                            class="mt-2 flex cursor-pointer items-center gap-2 font-medium"
                        >
                            <Paperclip class="size-4" />
                            Anexar documento
                            <input
                                type="file"
                                accept=".pdf,image/*"
                                class="sr-only"
                                @change="anexar($event, 'documento')"
                            />
                        </label>
                        <label
                            class="mt-2 flex cursor-pointer items-center gap-2 font-medium"
                        >
                            <Paperclip class="size-4" />
                            Anexar foto
                            <input
                                type="file"
                                accept="image/*"
                                class="sr-only"
                                @change="anexar($event, 'foto')"
                            />
                        </label>
                    </template>
                </div>

                <div
                    class="flex flex-col items-start gap-2 border-t border-border pt-4"
                >
                    <template v-if="pode('patrimonio.editar') && emUso">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 font-medium hover:text-primary"
                            @click="aberto = 'transferir'"
                        >
                            <ArrowLeftRight class="size-4" />
                            Transferir
                        </button>
                        <button
                            v-if="bem.status === 'ativo'"
                            type="button"
                            class="inline-flex items-center gap-2 font-medium hover:text-primary"
                            @click="aberto = 'emprestar'"
                        >
                            <HandHelping class="size-4" />
                            Emprestar
                        </button>
                        <button
                            v-if="bem.status === 'emprestado'"
                            type="button"
                            class="inline-flex items-center gap-2 font-medium hover:text-primary"
                            @click="
                                acao(
                                    patrimonio.devolver.url(bem.id),
                                    'Registrar a devolução?',
                                )
                            "
                        >
                            <HandHelping class="size-4" />
                            Registrar devolução
                        </button>
                        <button
                            v-if="bem.status !== 'emprestado'"
                            type="button"
                            class="inline-flex items-center gap-2 font-medium hover:text-primary"
                            @click="
                                acao(
                                    patrimonio.manutencao.url(bem.id),
                                    bem.status === 'ativo'
                                        ? 'Enviar para manutenção?'
                                        : 'Voltar a usar?',
                                )
                            "
                        >
                            <Wrench class="size-4" />
                            {{
                                bem.status === 'ativo'
                                    ? 'Enviar para manutenção'
                                    : 'Voltou da manutenção'
                            }}
                        </button>
                    </template>
                    <button
                        v-if="
                            pode('patrimonio.deletar') &&
                            emUso &&
                            !bem.baixa_pedida_por_mim
                        "
                        type="button"
                        class="inline-flex items-center gap-2 font-medium text-destructive"
                        @click="aberto = 'baixar'"
                    >
                        <Trash2 class="size-4" />
                        {{ bem.baixa_pendente ? 'Aprovar baixa' : 'Dar baixa' }}
                    </button>
                    <button
                        v-if="
                            bem.motivo_baixa === 'venda' &&
                            !emUso &&
                            !bem.lancamento_baixa_id &&
                            pode('financeiro.cadastrar')
                        "
                        type="button"
                        class="font-medium text-primary"
                        @click="aberto = 'venda'"
                    >
                        Lançar entrada da venda
                    </button>
                    <button
                        v-if="pode('patrimonio.deletar')"
                        type="button"
                        class="font-medium text-destructive"
                        @click="
                            confirmDelete(
                                'O bem sai das listas. A plaqueta não volta a ser usada.',
                                patrimonio.destroy.url(bem.id),
                            )
                        "
                    >
                        Remover cadastro
                    </button>
                </div>
            </section>
        </div>
    </div>

    <Modal
        :open="aberto === 'transferir'"
        title="Transferir bem"
        @close="aberto = null"
    >
        <form
            v-if="opcoes"
            class="flex flex-col gap-4"
            @submit.prevent="
                transferencia.post(
                    patrimonio.transferir.url(bem.id),
                    opcoesDeEnvio,
                )
            "
        >
            <CampoSelect
                v-model="transferencia.congregacao_id"
                label="Congregação"
                :opcoes="opcoes.congregacoes"
                :rotulo-vazio="null"
                :error="transferencia.errors.congregacao_id"
            />
            <CampoSelect
                v-model="transferencia.setor_id"
                label="Setor"
                :opcoes="setoresDoDestino"
                rotulo-vazio="Sem setor"
                :error="transferencia.errors.setor_id"
            />
            <CampoTexto v-model="transferencia.observacao" label="Observação" />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
            >
                Transferir
            </button>
        </form>
    </Modal>

    <Modal
        :open="aberto === 'emprestar'"
        title="Emprestar bem"
        @close="aberto = null"
    >
        <form
            v-if="opcoes"
            class="flex flex-col gap-4"
            @submit.prevent="
                emprestimo.post(patrimonio.emprestar.url(bem.id), opcoesDeEnvio)
            "
        >
            <CampoSelect
                v-model="emprestimo.membro_id"
                label="Membro"
                :opcoes="opcoes.membros"
                rotulo-vazio="Outra pessoa"
                :error="emprestimo.errors.membro_id"
            />
            <CampoTexto
                v-if="!emprestimo.membro_id"
                v-model="emprestimo.pessoa"
                label="Nome da pessoa"
                :error="emprestimo.errors.pessoa"
            />
            <CampoTexto
                v-model="emprestimo.previsao_devolucao"
                label="Devolver até"
                type="date"
                :error="emprestimo.errors.previsao_devolucao"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
            >
                Emprestar
            </button>
        </form>
    </Modal>

    <Modal :open="aberto === 'baixar'" title="Dar baixa" @close="aberto = null">
        <form
            v-if="opcoes"
            class="flex flex-col gap-4"
            @submit.prevent="
                baixa.post(patrimonio.baixar.url(bem.id), opcoesDeEnvio)
            "
        >
            <CampoSelect
                v-model="baixa.motivo"
                label="Motivo"
                :opcoes="opcoes.motivos"
                rotulo-vazio="Escolha"
                :error="baixa.errors.motivo"
            />
            <div v-if="baixa.motivo === 'venda'">
                <label class="field-label">Valor da venda</label>
                <MoneyInput v-model="baixa.valor" />
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-destructive px-4 py-2.5 text-sm font-medium text-white"
            >
                Confirmar
            </button>
        </form>
    </Modal>

    <Modal
        :open="aberto === 'venda'"
        title="Lançar entrada da venda"
        @close="aberto = null"
    >
        <form
            class="flex flex-col gap-4"
            @submit.prevent="
                venda.post(patrimonio.venda.url(bem.id), opcoesDeEnvio)
            "
        >
            <CampoSelect
                v-model="venda.conta_id"
                label="Conta"
                :opcoes="contas"
                rotulo-vazio="Escolha"
                :error="venda.errors.conta_id"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
            >
                Lançar
            </button>
        </form>
    </Modal>

    <BemFormModal
        v-if="opcoes"
        :open="modalEdicao"
        :bem="bem"
        :opcoes="opcoes"
        @close="modalEdicao = false"
    />
</template>
