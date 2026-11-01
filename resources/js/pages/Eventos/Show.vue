<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Ban,
    CalendarDays,
    Eye,
    FileSpreadsheet,
    FileText,
    Images,
    Link2,
    Plus,
    Send,
    Pencil,
    Trash2,
    UsersRound,
    Wallet,
    UserPlus,
} from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { hojeIso } from '@/lib/datas';
import Abas from '@/components/Abas.vue';
import type { Aba } from '@/components/Abas.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import EventoFormModal from '@/components/eventos/EventoFormModal.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarTelefone } from '@/lib/mascaras';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { paraOpcoes } from '@/lib/opcoes';
import { usePermissoes } from '@/composables/usePermissoes';
import * as albunsRoutes from '@/routes/albuns';
import * as eventosRoutes from '@/routes/eventos';
import * as inscricoesRoutes from '@/routes/eventos/inscricoes';
import * as presencasRoutes from '@/routes/eventos/presencas';
import * as movimentosRoutes from '@/routes/eventos/movimentos';
import * as cardapiosRoutes from '@/routes/eventos/cardapios';
import * as comprasRoutes from '@/routes/eventos/compras';
import * as cantinaRoutes from '@/routes/eventos/cantina';
import * as equipesRoutes from '@/routes/eventos/equipes';
import * as inscritosRoutes from '@/routes/eventos/inscritos';
import * as financeiroRoutes from '@/routes/eventos/financeiro';
import * as inscricaoPublicaRoutes from '@/routes/eventos/inscricao-publica';

type Inscricao = {
    id: number;
    nome: string;
    membro_id: number | null;
    pode_virar_visitante: boolean;
    telefone: string | null;
    data_inscricao: string;
    valor_pago: string;
    forma_pagamento: string | null;
    status: string;
    status_rotulo: string;
    status_tom: string;
    pelo_link: boolean;
    email: string | null;
    observacoes: string | null;
    entradas: string[];
    pagamento: {
        status: string;
        status_rotulo: string;
        status_tom: string;
        requer_revisao: boolean;
        metodo: string;
        valor: string;
        pago_em: string | null;
    } | null;
};

type Presenca = {
    id: number;
    nome: string;
    data: string;
    presente: boolean;
    avulso: boolean;
};

type Movimento = {
    id: number;
    tipo: string;
    tipo_rotulo: string;
    tipo_tom: string;
    categoria: string;
    categoria_rotulo: string;
    descricao: string;
    valor: string;
    data: string;
    automatico: boolean;
    registrado_por: string | null;
};

type Compra = {
    id: number;
    item: string;
    quantidade: string;
    unidade: string | null;
    valor_previsto: string | null;
    valor_pago: string | null;
    comprado: boolean;
    responsavel: string | null;
};

type ItemCantina = {
    id: number;
    produto: string;
    preco_venda: string;
    quantidade_vendida: number;
    total: number;
};

type Equipe = {
    id: number;
    area: string;
    observacoes: string | null;
    membros: { id: number; nome: string }[];
};

const props = defineProps<{
    evento: {
        id: number;
        nome: string;
        descricao: string | null;
        local: string | null;
        congregacao_id: number | null;
        congregacao_nome: string | null;
        departamento_id: number | null;
        departamento_nome: string | null;
        data_inicio: string;
        data_fim: string;
        datas: string[];
        dias: number;
        status: string;
        status_rotulo: string;
        status_tom: string;
        valor_inscricao: string;
        vagas: number | null;
        inscritos: number;
        tem_vaga: boolean;
        saldo: number;
        inscricao_publica: boolean;
        publico_inscricao: string;
        link_publico: string | null;
        inscricoes_publicas_abertas: boolean;
    };
    inscricoes: Inscricao[];
    presencas: Presenca[];
    financeiro: {
        resumo: {
            entradas: number;
            saidas: number;
            saldo: number;
            por_categoria: {
                categoria: string;
                entradas: number;
                saidas: number;
            }[];
        };
        movimentos: Movimento[];
    };
    cardapios: {
        id: number;
        data: string | null;
        refeicao: string;
        descricao: string | null;
    }[];
    compras: {
        itens: Compra[];
        total_previsto: number;
        total_realizado: number;
    };
    cantina: { itens: ItemCantina[]; total: number };
    equipes: Equipe[];
    membros: { value: string; label: string }[];
    congregacoes: OpcaoCongregacao[];
    departamentos: { value: string; label: string }[];
    opcoes: {
        status: { value: string; label: string }[];
        status_inscricao: { value: string; label: string }[];
        publicos: { value: string; label: string }[];
        tipos_movimento: { value: string; label: string }[];
        categorias_movimento: { value: string; label: string }[];
    };
    pode_lancar: boolean;
    pode_reenviar: boolean;
    album: {
        id: number;
        titulo: string;
        publico: boolean;
        total_fotos: number;
    } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Eventos', href: '/eventos' },
            { title: 'Evento', href: '/eventos' },
        ],
    },
});

const { confirmAction, confirmDelete, toastError, toastSuccess } = useSwal();

const abaAtual = ref('inscricoes');
const modalEdicao = ref(false);

function removerEvento(): void {
    void confirmDelete(
        `O evento ${props.evento.nome} será removido.`,
        eventosRoutes.destroy.url(props.evento.id),
    );
}

const { pode } = usePermissoes();

function abrirAlbum(): void {
    router.post(eventosRoutes.album.url(props.evento.id));
}

const abas = computed<Aba[]>(() => [
    {
        id: 'inscricoes',
        rotulo: 'Inscrições',
        contador: props.inscricoes.length,
    },
    { id: 'presenca', rotulo: 'Presença', contador: props.presencas.length },
    {
        id: 'financeiro',
        rotulo: 'Financeiro',
        contador: props.financeiro.movimentos.length,
    },
    { id: 'cardapio', rotulo: 'Cardápio', contador: props.cardapios.length },
    { id: 'compras', rotulo: 'Compras', contador: props.compras.itens.length },
    { id: 'cantina', rotulo: 'Cantina', contador: props.cantina.itens.length },
    { id: 'equipes', rotulo: 'Equipes', contador: props.equipes.length },
    {
        id: 'fotos',
        rotulo: 'Fotos',
        contador: props.album?.total_fotos ?? null,
    },
]);

function moeda(valor: number | string | null): string {
    if (valor === null) {
        return '—';
    }

    return Number(valor).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });
}

const hoje = hojeIso();

/** Opções de resposta padrão dos formulários das abas. */
const opcoesDoPost = {
    preserveScroll: true,
    onError: () => toastError('Confira os campos destacados.'),
};

// ------------------------------------------------------------- Inscrições
const modalInscricao = ref(false);

const formInscricao = useForm({
    membro_id: null as string | null,
    nome_visitante: null as string | null,
    telefone_visitante: null as string | null,
    data_inscricao: hoje,
    valor_pago: props.evento.valor_inscricao as number | string,
    forma_pagamento: null as string | null,
    status: 'confirmada',
    observacoes: null as string | null,
});

function abrirInscricao(): void {
    formInscricao.reset();
    formInscricao.clearErrors();
    formInscricao.data_inscricao = hoje;
    formInscricao.valor_pago = props.evento.valor_inscricao;
    formInscricao.status = 'confirmada';
    modalInscricao.value = true;
}

function salvarInscricao(): void {
    formInscricao.post(inscricoesRoutes.store.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => {
            modalInscricao.value = false;
        },
    });
}

async function cancelarInscricao(inscricao: Inscricao): Promise<void> {
    if (
        inscricao.pagamento?.status === 'pago' &&
        !(await confirmAction(
            'Cancelar e estornar?',
            `${moeda(inscricao.valor_pago)} voltam para a pessoa pelo Mercado Pago.`,
            'Cancelar e estornar',
        ))
    ) {
        return;
    }

    router.post(
        inscricoesRoutes.cancelar.url({
            evento: props.evento.id,
            inscricao: inscricao.id,
        }),
        {},
        { preserveScroll: true },
    );
}

const inscritoAberto = ref<Inscricao | null>(null);

const formCredencial = useForm({ email: '' });

function abrirInscrito(inscricao: Inscricao): void {
    formCredencial.clearErrors();
    formCredencial.email = inscricao.email ?? '';
    inscritoAberto.value = inscricao;
}

function reenviarCredencial(): void {
    if (!inscritoAberto.value) {
        return;
    }

    formCredencial.post(
        inscricoesRoutes.reenviarCredencial.url({
            evento: props.evento.id,
            inscricao: inscritoAberto.value.id,
        }),
        {
            ...opcoesDoPost,
            onSuccess: () => {
                inscritoAberto.value = null;
            },
        },
    );
}

const formPublico = useForm({
    inscricao_publica: props.evento.inscricao_publica,
    publico_inscricao: props.evento.publico_inscricao,
});

function salvarInscricaoPublica(): void {
    formPublico.put(
        inscricaoPublicaRoutes.atualizar.url(props.evento.id),
        opcoesDoPost,
    );
}

async function copiarLink(): Promise<void> {
    if (!props.evento.link_publico) {
        return;
    }

    try {
        await navigator.clipboard.writeText(props.evento.link_publico);
        toastSuccess('Link copiado.');
    } catch {
        toastError('Não foi possível copiar. Selecione o link e copie à mão.');
    }
}

// --------------------------------------------------------------- Presença
const dataDaChamada = ref(props.evento.datas[0] ?? hoje);
const rascunhoPresenca = reactive<Record<number, boolean>>({});

const presencasDoDia = computed(() =>
    props.presencas.filter((p) => p.data === dataDaChamada.value),
);

function prepararChamada(): void {
    for (const presenca of presencasDoDia.value) {
        rascunhoPresenca[presenca.id] = presenca.presente;
    }
}

const formGerarLista = useForm({ data_presenca: '' });
const formAvulso = useForm({ nome_avulso: '', data_presenca: '' });

function gerarLista(): void {
    formGerarLista.data_presenca = dataDaChamada.value;
    formGerarLista.post(presencasRoutes.gerar.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => prepararChamada(),
    });
}

function salvarChamada(): void {
    router.post(
        presencasRoutes.registrar.url(props.evento.id),
        { presencas: { ...rascunhoPresenca } },
        { preserveScroll: true },
    );
}

function adicionarAvulso(): void {
    formAvulso.data_presenca = dataDaChamada.value;
    formAvulso.post(presencasRoutes.avulsa.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => formAvulso.reset(),
    });
}

// ------------------------------------------------------------- Financeiro
const formMovimento = useForm({
    tipo: 'entrada',
    categoria: 'oferta',
    descricao: '',
    valor: '' as number | string,
    data_movimento: hoje,
});

function salvarMovimento(): void {
    formMovimento.post(movimentosRoutes.store.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => {
            formMovimento.reset();
            formMovimento.data_movimento = hoje;
        },
    });
}

function removerMovimento(movimento: Movimento): void {
    void confirmDelete(
        `O lançamento "${movimento.descricao}" será removido.`,
        movimentosRoutes.destroy.url({
            evento: props.evento.id,
            movimento: movimento.id,
        }),
        { preserveState: true },
    );
}

// --------------------------------------------------------------- Cardápio
const formCardapio = useForm({
    data_cardapio: null as string | null,
    refeicao: '',
    descricao: null as string | null,
});

function salvarCardapio(): void {
    formCardapio.post(cardapiosRoutes.store.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => formCardapio.reset(),
    });
}

// ---------------------------------------------------------------- Compras
const formCompra = useForm({
    item: '',
    quantidade: 1 as number | string,
    unidade: null as string | null,
    valor_previsto: null as number | string | null,
    valor_pago: null as number | string | null,
    comprado: false,
    responsavel: null as string | null,
});

function salvarCompra(): void {
    formCompra.post(comprasRoutes.store.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => formCompra.reset(),
    });
}

/** Marcar como comprado (com valor pago) é o que gera a saída no financeiro. */
function alternarComprado(compra: Compra): void {
    router.put(
        comprasRoutes.update.url({
            evento: props.evento.id,
            compra: compra.id,
        }),
        {
            item: compra.item,
            quantidade: compra.quantidade,
            unidade: compra.unidade,
            valor_previsto: compra.valor_previsto,
            valor_pago: compra.valor_pago,
            comprado: !compra.comprado,
            responsavel: compra.responsavel,
        },
        { preserveScroll: true },
    );
}

// ---------------------------------------------------------------- Cantina
const formCantina = useForm({
    produto: '',
    preco_venda: '' as number | string,
    quantidade_vendida: 0 as number | string,
});

function salvarCantina(): void {
    formCantina.post(cantinaRoutes.store.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => formCantina.reset(),
    });
}

// ---------------------------------------------------------------- Equipes
const formEquipe = useForm({
    area: '',
    observacoes: null as string | null,
    membros: [] as number[],
});

function alternarMembroDaEquipe(id: number, marcado: boolean): void {
    formEquipe.membros = marcado
        ? [...formEquipe.membros, id]
        : formEquipe.membros.filter((membro) => membro !== id);
}

function salvarEquipe(): void {
    formEquipe.post(equipesRoutes.store.url(props.evento.id), {
        ...opcoesDoPost,
        onSuccess: () => formEquipe.reset(),
    });
}

function excluirLinha(url: string, mensagem: string): void {
    void confirmDelete(mensagem, url, { preserveState: true });
}

/** Os dias do evento como opcoes, ja no formato dd/mm/aaaa. */
const opcoesDeDataDoEvento = computed(() =>
    paraOpcoes(
        props.evento.datas,
        (data) => data,
        (data) => formatarData(data),
    ),
);
</script>

<template>
    <Head :title="evento.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="evento.nome"
            :description="`${formatarData(evento.data_inicio)} – ${formatarData(evento.data_fim)} · ${evento.local ?? 'Sem local'} · ${evento.congregacao_nome ?? 'IBPaz'}`"
            eyebrow="Evento"
        >
            <template #actions>
                <Link
                    :href="eventosRoutes.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
                <a
                    :href="financeiroRoutes.pdf.url(evento.id)"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <FileText class="size-4" />
                    Relatório financeiro
                </a>
                <a
                    :href="inscritosRoutes.exportar.url(evento.id)"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <FileSpreadsheet class="size-4" />
                    Inscritos (Excel)
                </a>
                <button
                    v-if="pode('eventos.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="modalEdicao = true"
                >
                    <Pencil class="size-4" />
                    Editar evento
                </button>
                <button
                    v-if="pode('eventos.deletar') && evento.inscritos === 0"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-destructive/30 px-4 py-2.5 text-sm font-medium text-destructive transition-colors hover:bg-destructive/10"
                    @click="removerEvento"
                >
                    <Trash2 class="size-4" />
                    Remover evento
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Inscritos"
                :value="
                    evento.vagas
                        ? `${evento.inscritos}/${evento.vagas}`
                        : String(evento.inscritos)
                "
                :icon="UsersRound"
                :tone="evento.tem_vaga ? 'primary' : 'warning'"
                :footer="evento.tem_vaga ? undefined : 'Vagas esgotadas'"
            />
            <StatCard
                label="Saldo do evento"
                :value="moeda(evento.saldo)"
                :icon="Wallet"
                :tone="evento.saldo >= 0 ? 'success' : 'danger'"
            />
            <StatCard
                label="Duração"
                :value="String(evento.dias)"
                unit="dias"
                :icon="CalendarDays"
                tone="info"
            />
            <StatCard
                label="Situação"
                :value="evento.status_rotulo"
                :icon="CalendarDays"
                :tone="evento.status_tom === 'neutral' ? 'info' : 'purple'"
                :footer="
                    pode_lancar ? undefined : 'Evento fechado — somente leitura'
                "
            />
        </div>

        <Abas v-model="abaAtual" :abas="abas" />

        <!-- ======================================================= Inscrições -->
        <section
            v-if="abaAtual === 'inscricoes'"
            class="adm-card overflow-hidden"
        >
            <header
                class="flex items-center justify-between gap-3 border-b border-[color:var(--border-soft)] px-4 py-3"
            >
                <h2 class="adm-title text-sm">Inscrições</h2>
                <button
                    v-if="pode_lancar"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-[10px] bg-primary px-3 py-1.5 text-[12.5px] font-semibold text-primary-foreground"
                    @click="abrirInscricao"
                >
                    <Plus class="size-3.5" />
                    Inscrever
                </button>
            </header>

            <form
                class="flex flex-col gap-3 border-b border-[color:var(--border-soft)] px-4 py-4"
                @submit.prevent="salvarInscricaoPublica"
            >
                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <CheckboxField
                        v-model="formPublico.inscricao_publica"
                        label="Inscrição pelo link"
                        description="A própria pessoa se inscreve, sem login."
                        :disabled="!pode_lancar"
                        :error="formPublico.errors.inscricao_publica"
                    />
                    <CampoSelect
                        v-model="formPublico.publico_inscricao"
                        label="Quem pode se inscrever"
                        :opcoes="opcoes.publicos"
                        :rotulo-vazio="null"
                        :error="formPublico.errors.publico_inscricao"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        v-if="pode_lancar"
                        type="submit"
                        :disabled="formPublico.processing"
                        class="rounded-[10px] border border-border px-3 py-1.5 text-[12.5px] font-medium text-foreground transition-colors hover:bg-secondary disabled:opacity-60"
                    >
                        Salvar
                    </button>
                    <button
                        v-if="evento.inscricao_publica && evento.link_publico"
                        type="button"
                        class="inline-flex items-center gap-1.5 text-[12.5px] font-medium text-primary"
                        @click="copiarLink"
                    >
                        <Link2 class="size-3.5" />
                        Copiar link de inscrição
                    </button>
                    <span
                        v-if="
                            evento.inscricao_publica &&
                            !evento.inscricoes_publicas_abertas
                        "
                        class="text-[12px] text-muted-foreground"
                    >
                        O link só recebe inscrições com o evento em "Inscrições
                        abertas" ou "Em andamento".
                    </span>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Inscrito</th>
                            <th>Telefone</th>
                            <th>Data</th>
                            <th>Valor pago</th>
                            <th>Situação</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="inscricao in inscricoes" :key="inscricao.id">
                            <td>
                                <div class="flex flex-col">
                                    <button
                                        type="button"
                                        class="text-left font-medium hover:text-primary"
                                        @click="abrirInscrito(inscricao)"
                                    >
                                        {{ inscricao.nome }}
                                    </button>
                                    <span
                                        class="text-[11.5px] text-muted-foreground"
                                    >
                                        {{
                                            inscricao.membro_id
                                                ? 'Membro'
                                                : 'Visitante'
                                        }}{{
                                            inscricao.pelo_link
                                                ? ' · pelo link'
                                                : ''
                                        }}
                                    </span>
                                </div>
                            </td>
                            <td class="text-muted-foreground">
                                {{
                                    formatarTelefone(inscricao.telefone) || '—'
                                }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ formatarData(inscricao.data_inscricao) }}
                            </td>
                            <td>{{ moeda(inscricao.valor_pago) }}</td>
                            <td>
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <StatusTag :tone="inscricao.status_tom">
                                        {{ inscricao.status_rotulo }}
                                    </StatusTag>
                                    <StatusTag
                                        v-if="inscricao.pagamento"
                                        :tone="inscricao.pagamento.status_tom"
                                    >
                                        {{ inscricao.pagamento.status_rotulo }}
                                    </StatusTag>
                                    <StatusTag
                                        v-if="
                                            inscricao.pagamento?.requer_revisao
                                        "
                                        tone="danger"
                                    >
                                        Conferir no Mercado Pago
                                    </StatusTag>
                                </div>
                            </td>
                            <td class="text-right">
                                <MenuDeAcoes>
                                    <ItemDeAcao
                                        :icone="Eye"
                                        rotulo="Ver inscrito"
                                        @selecionar="abrirInscrito(inscricao)"
                                    />
                                    <ItemDeAcao
                                        v-if="
                                            inscricao.pode_virar_visitante &&
                                            pode('visitantes.cadastrar')
                                        "
                                        :icone="UserPlus"
                                        rotulo="Cadastrar como visitante"
                                        @selecionar="
                                            router.post(
                                                inscricoesRoutes.visitante.url({
                                                    evento: evento.id,
                                                    inscricao: inscricao.id,
                                                }),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        "
                                    />
                                    <ItemDeAcao
                                        :icone="FileText"
                                        rotulo="Ficha de inscrição"
                                        :href="
                                            inscricoesRoutes.ficha.url({
                                                evento: evento.id,
                                                inscricao: inscricao.id,
                                            })
                                        "
                                        externo
                                    />
                                    <ItemDeAcao
                                        v-if="
                                            pode_lancar &&
                                            inscricao.status !== 'cancelada'
                                        "
                                        :icone="Ban"
                                        rotulo="Cancelar inscrição"
                                        destrutivo
                                        @selecionar="
                                            cancelarInscricao(inscricao)
                                        "
                                    />
                                </MenuDeAcoes>
                            </td>
                        </tr>

                        <tr v-if="inscricoes.length === 0">
                            <td
                                colspan="6"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma inscrição registrada.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- ========================================================= Presença -->
        <section v-if="abaAtual === 'presenca'" class="flex flex-col gap-4">
            <div class="adm-card flex flex-wrap items-end gap-3 p-4">
                <div>
                    <label class="field-label" for="presenca-data">Dia</label>
                    <div id="presenca-data" class="mt-1">
                        <SimpleSelect
                            v-model="dataDaChamada"
                            :options="opcoesDeDataDoEvento"
                            @update:model-value="prepararChamada"
                        />
                    </div>
                </div>

                <button
                    v-if="pode_lancar"
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="gerarLista"
                >
                    Gerar lista das inscrições confirmadas
                </button>

                <a
                    :href="
                        presencasRoutes.pdf.url(evento.id, {
                            query: { data_presenca: dataDaChamada },
                        })
                    "
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <FileText class="size-4" />
                    Lista para assinar
                </a>
            </div>

            <div
                v-if="pode_lancar"
                class="adm-card flex flex-wrap items-end gap-3 p-4"
            >
                <div class="flex-1">
                    <CampoTexto
                        v-model="formAvulso.nome_avulso"
                        label="Presença avulsa (quem veio sem inscrição)"
                        :error="formAvulso.errors.nome_avulso"
                    />
                </div>
                <button
                    type="button"
                    :disabled="formAvulso.processing"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                    @click="adicionarAvulso"
                >
                    Adicionar
                </button>
            </div>

            <div class="adm-card overflow-hidden">
                <ul class="flex flex-col">
                    <li
                        v-for="presenca in presencasDoDia"
                        :key="presenca.id"
                        class="flex items-center justify-between gap-3 border-b border-[color:var(--border-soft)] px-4 py-2.5 last:border-0"
                    >
                        <div class="flex-1">
                            <CheckboxField
                                v-model="rascunhoPresenca[presenca.id]"
                                :label="presenca.nome"
                                :disabled="!pode_lancar"
                            />
                        </div>
                        <StatusTag v-if="presenca.avulso" tone="info"
                            >avulso</StatusTag
                        >
                    </li>

                    <li
                        v-if="presencasDoDia.length === 0"
                        class="px-4 py-12 text-center text-[13px] text-muted-foreground"
                    >
                        Nenhum nome na lista deste dia. Gere a lista a partir
                        das inscrições confirmadas.
                    </li>
                </ul>

                <div
                    v-if="pode_lancar && presencasDoDia.length > 0"
                    class="flex justify-end border-t border-[color:var(--border-soft)] p-3"
                >
                    <button
                        type="button"
                        class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground"
                        @click="salvarChamada"
                    >
                        Salvar chamada
                    </button>
                </div>
            </div>
        </section>

        <!-- ====================================================== Financeiro -->
        <section v-if="abaAtual === 'financeiro'" class="flex flex-col gap-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Entradas"
                    :value="moeda(financeiro.resumo.entradas)"
                    :icon="Wallet"
                    tone="success"
                />
                <StatCard
                    label="Saídas"
                    :value="moeda(financeiro.resumo.saidas)"
                    :icon="Wallet"
                    tone="danger"
                />
                <StatCard
                    label="Saldo"
                    :value="moeda(financeiro.resumo.saldo)"
                    :icon="Wallet"
                    :tone="financeiro.resumo.saldo >= 0 ? 'success' : 'danger'"
                />
            </div>

            <div v-if="pode_lancar" class="adm-card p-4">
                <p class="adm-eyebrow mb-3">Lançamento manual</p>
                <div class="grid gap-3 sm:grid-cols-5">
                    <CampoSelect
                        v-model="formMovimento.tipo"
                        label="Tipo"
                        :opcoes="opcoes.tipos_movimento"
                        :rotulo-vazio="null"
                        :error="formMovimento.errors.tipo"
                    />
                    <CampoSelect
                        v-model="formMovimento.categoria"
                        label="Categoria"
                        :opcoes="opcoes.categorias_movimento"
                        :rotulo-vazio="null"
                        :error="formMovimento.errors.categoria"
                    />
                    <CampoTexto
                        v-model="formMovimento.descricao"
                        label="Descrição"
                        :error="formMovimento.errors.descricao"
                    />
                    <div>
                        <label class="field-label" for="mov-valor">Valor</label>
                        <input
                            id="mov-valor"
                            v-model="formMovimento.valor"
                            type="number"
                            step="0.01"
                            min="0"
                            class="field-input mt-1"
                        />
                        <InputError :message="formMovimento.errors.valor" />
                    </div>
                    <div>
                        <label class="field-label" for="mov-data">Data</label>
                        <input
                            id="mov-data"
                            v-model="formMovimento.data_movimento"
                            type="date"
                            class="field-input mt-1"
                        />
                        <InputError
                            :message="formMovimento.errors.data_movimento"
                        />
                    </div>
                </div>
                <div class="mt-3 flex justify-end">
                    <button
                        type="button"
                        :disabled="formMovimento.processing"
                        class="rounded-[10px] bg-primary px-4 py-2 text-[13px] font-semibold text-primary-foreground disabled:opacity-60"
                        @click="salvarMovimento"
                    >
                        Lançar
                    </button>
                </div>
                <p class="mt-2 text-[11.5px] text-muted-foreground">
                    Inscrições, compras e cantina são lançadas automaticamente
                    pelas próprias abas.
                </p>
            </div>

            <div class="adm-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Tipo</th>
                                <th>Categoria</th>
                                <th>Descrição</th>
                                <th class="text-right">Valor</th>
                                <th class="text-right">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="movimento in financeiro.movimentos"
                                :key="movimento.id"
                            >
                                <td class="text-muted-foreground">
                                    {{ formatarData(movimento.data) }}
                                </td>
                                <td>
                                    <StatusTag :tone="movimento.tipo_tom">
                                        {{ movimento.tipo_rotulo }}
                                    </StatusTag>
                                </td>
                                <td class="text-muted-foreground">
                                    {{ movimento.categoria_rotulo }}
                                </td>
                                <td>
                                    {{ movimento.descricao }}
                                    <span
                                        v-if="movimento.automatico"
                                        class="ml-1 font-mono text-[10px] text-muted-foreground"
                                    >
                                        auto
                                    </span>
                                </td>
                                <td
                                    class="text-right font-medium"
                                    :class="
                                        movimento.tipo === 'entrada'
                                            ? 'text-success'
                                            : 'text-destructive'
                                    "
                                >
                                    {{
                                        movimento.tipo === 'entrada' ? '+' : '−'
                                    }}
                                    {{ moeda(movimento.valor) }}
                                </td>
                                <td class="text-right">
                                    <MenuDeAcoes
                                        v-if="
                                            pode_lancar && !movimento.automatico
                                        "
                                    >
                                        <ItemDeAcao
                                            :icone="Trash2"
                                            rotulo="Remover lançamento"
                                            destrutivo
                                            @selecionar="
                                                removerMovimento(movimento)
                                            "
                                        />
                                    </MenuDeAcoes>
                                </td>
                            </tr>

                            <tr v-if="financeiro.movimentos.length === 0">
                                <td
                                    colspan="6"
                                    class="py-12 text-center text-[13px] text-muted-foreground"
                                >
                                    Nenhum lançamento registrado.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ======================================================== Cardápio -->
        <section v-if="abaAtual === 'cardapio'" class="flex flex-col gap-4">
            <div v-if="pode_lancar" class="adm-card p-4">
                <div class="grid gap-3 sm:grid-cols-[160px_200px_1fr_auto]">
                    <div>
                        <label class="field-label" for="card-data">Dia</label>
                        <input
                            id="card-data"
                            v-model="formCardapio.data_cardapio"
                            type="date"
                            class="field-input mt-1"
                        />
                        <InputError
                            :message="formCardapio.errors.data_cardapio"
                        />
                    </div>
                    <CampoTexto
                        v-model="formCardapio.refeicao"
                        label="Refeição"
                        placeholder="Almoço"
                        :error="formCardapio.errors.refeicao"
                    />
                    <CampoTexto
                        v-model="formCardapio.descricao"
                        label="Cardápio"
                        placeholder="Arroz, feijão, carne assada e salada"
                        :error="formCardapio.errors.descricao"
                    />
                    <button
                        type="button"
                        :disabled="formCardapio.processing"
                        class="mb-0.5 self-end rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                        @click="salvarCardapio"
                    >
                        Adicionar
                    </button>
                </div>
            </div>

            <div class="adm-card overflow-hidden">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Dia</th>
                            <th>Refeição</th>
                            <th>Cardápio</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="cardapio in cardapios" :key="cardapio.id">
                            <td class="text-muted-foreground">
                                {{ formatarData(cardapio.data) || '—' }}
                            </td>
                            <td class="font-medium">{{ cardapio.refeicao }}</td>
                            <td class="text-muted-foreground">
                                {{ cardapio.descricao ?? '—' }}
                            </td>
                            <td class="text-right">
                                <MenuDeAcoes v-if="pode_lancar">
                                    <ItemDeAcao
                                        :icone="Trash2"
                                        rotulo="Remover cardápio"
                                        destrutivo
                                        @selecionar="
                                            excluirLinha(
                                                cardapiosRoutes.destroy.url({
                                                    evento: evento.id,
                                                    cardapio: cardapio.id,
                                                }),
                                                `O cardápio de ${cardapio.refeicao} será removido.`,
                                            )
                                        "
                                    />
                                </MenuDeAcoes>
                            </td>
                        </tr>

                        <tr v-if="cardapios.length === 0">
                            <td
                                colspan="4"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum cardápio cadastrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- ========================================================= Compras -->
        <section v-if="abaAtual === 'compras'" class="flex flex-col gap-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <StatCard
                    label="Previsto"
                    :value="moeda(compras.total_previsto)"
                    :icon="Wallet"
                    tone="info"
                />
                <StatCard
                    label="Realizado"
                    :value="moeda(compras.total_realizado)"
                    :icon="Wallet"
                    :tone="
                        compras.total_realizado > compras.total_previsto
                            ? 'warning'
                            : 'success'
                    "
                    :footer="
                        compras.total_realizado > compras.total_previsto
                            ? 'Acima do previsto'
                            : 'Dentro do previsto'
                    "
                />
            </div>

            <div v-if="pode_lancar" class="adm-card p-4">
                <div class="grid gap-3 sm:grid-cols-6">
                    <div class="sm:col-span-2">
                        <CampoTexto
                            v-model="formCompra.item"
                            label="Item"
                            :error="formCompra.errors.item"
                        />
                    </div>
                    <div>
                        <label class="field-label" for="compra-qtd">Qtd.</label>
                        <input
                            id="compra-qtd"
                            v-model="formCompra.quantidade"
                            type="number"
                            step="0.01"
                            min="0.01"
                            class="field-input mt-1"
                        />
                        <InputError :message="formCompra.errors.quantidade" />
                    </div>
                    <CampoTexto
                        v-model="formCompra.unidade"
                        label="Unidade"
                        placeholder="kg, un, cx"
                        :error="formCompra.errors.unidade"
                    />
                    <div>
                        <label class="field-label" for="compra-prev">
                            Previsto
                        </label>
                        <input
                            id="compra-prev"
                            v-model="formCompra.valor_previsto"
                            type="number"
                            step="0.01"
                            min="0"
                            class="field-input mt-1"
                        />
                        <InputError
                            :message="formCompra.errors.valor_previsto"
                        />
                    </div>
                    <button
                        type="button"
                        :disabled="formCompra.processing"
                        class="mb-0.5 self-end rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                        @click="salvarCompra"
                    >
                        Adicionar
                    </button>
                </div>
            </div>

            <div class="adm-card overflow-hidden">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Qtd.</th>
                            <th>Previsto</th>
                            <th>Pago</th>
                            <th>Responsável</th>
                            <th class="text-right">Comprado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="compra in compras.itens" :key="compra.id">
                            <td class="font-medium">{{ compra.item }}</td>
                            <td class="text-muted-foreground">
                                {{ Number(compra.quantidade) }}
                                {{ compra.unidade ?? '' }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ moeda(compra.valor_previsto) }}
                            </td>
                            <td>{{ moeda(compra.valor_pago) }}</td>
                            <td class="text-muted-foreground">
                                {{ compra.responsavel ?? '—' }}
                            </td>
                            <td class="text-right">
                                <button
                                    type="button"
                                    :disabled="!pode_lancar"
                                    class="disabled:cursor-not-allowed"
                                    @click="alternarComprado(compra)"
                                >
                                    <StatusTag
                                        :tone="
                                            compra.comprado
                                                ? 'success'
                                                : 'neutral'
                                        "
                                    >
                                        {{
                                            compra.comprado
                                                ? 'Comprado'
                                                : 'Pendente'
                                        }}
                                    </StatusTag>
                                </button>
                            </td>
                        </tr>

                        <tr v-if="compras.itens.length === 0">
                            <td
                                colspan="6"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum item na lista de compras.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- ========================================================= Cantina -->
        <section v-if="abaAtual === 'cantina'" class="flex flex-col gap-4">
            <StatCard
                label="Total vendido na cantina"
                :value="moeda(cantina.total)"
                :icon="Wallet"
                tone="success"
                footer="Lançado automaticamente como entrada no financeiro"
            />

            <div v-if="pode_lancar" class="adm-card p-4">
                <div class="grid gap-3 sm:grid-cols-[1fr_160px_160px_auto]">
                    <CampoTexto
                        v-model="formCantina.produto"
                        label="Produto"
                        :error="formCantina.errors.produto"
                    />
                    <div>
                        <label class="field-label" for="cantina-preco">
                            Preço
                        </label>
                        <input
                            id="cantina-preco"
                            v-model="formCantina.preco_venda"
                            type="number"
                            step="0.01"
                            min="0"
                            class="field-input mt-1"
                        />
                        <InputError :message="formCantina.errors.preco_venda" />
                    </div>
                    <div>
                        <label class="field-label" for="cantina-qtd">
                            Vendidos
                        </label>
                        <input
                            id="cantina-qtd"
                            v-model="formCantina.quantidade_vendida"
                            type="number"
                            min="0"
                            class="field-input mt-1"
                        />
                        <InputError
                            :message="formCantina.errors.quantidade_vendida"
                        />
                    </div>
                    <button
                        type="button"
                        :disabled="formCantina.processing"
                        class="mb-0.5 self-end rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                        @click="salvarCantina"
                    >
                        Registrar
                    </button>
                </div>
            </div>

            <div class="adm-card overflow-hidden">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>Preço</th>
                            <th>Vendidos</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in cantina.itens" :key="item.id">
                            <td class="font-medium">{{ item.produto }}</td>
                            <td>{{ moeda(item.preco_venda) }}</td>
                            <td>{{ item.quantidade_vendida }}</td>
                            <td class="text-right font-medium text-success">
                                {{ moeda(item.total) }}
                            </td>
                            <td class="text-right">
                                <MenuDeAcoes v-if="pode_lancar">
                                    <ItemDeAcao
                                        :icone="Trash2"
                                        rotulo="Remover produto"
                                        destrutivo
                                        @selecionar="
                                            excluirLinha(
                                                cantinaRoutes.destroy.url({
                                                    evento: evento.id,
                                                    item: item.id,
                                                }),
                                                `${item.produto} sairá da cantina e do financeiro.`,
                                            )
                                        "
                                    />
                                </MenuDeAcoes>
                            </td>
                        </tr>

                        <tr v-if="cantina.itens.length === 0">
                            <td
                                colspan="5"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum produto registrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- ========================================================= Equipes -->
        <section
            v-if="abaAtual === 'fotos'"
            class="adm-card flex flex-col items-start gap-3 p-6"
        >
            <template v-if="album">
                <div class="flex items-center gap-2">
                    <Images class="size-4 text-muted-foreground" />
                    <h3 class="adm-title text-base">{{ album.titulo }}</h3>
                    <StatusTag :tone="album.publico ? 'success' : 'neutral'">
                        {{ album.publico ? 'Publicado' : 'Privado' }}
                    </StatusTag>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ album.total_fotos }} foto(s) neste álbum.
                </p>
                <Link
                    v-if="pode('galeria.visualizar')"
                    :href="albunsRoutes.show.url(album.id)"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                >
                    Abrir álbum
                </Link>
            </template>

            <template v-else>
                <p class="text-sm text-muted-foreground">
                    Este evento ainda não tem álbum. Ele fica na galeria de
                    fotos, vinculado ao evento, e nasce privado.
                </p>
                <button
                    v-if="pode('galeria.cadastrar')"
                    type="button"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirAlbum"
                >
                    Criar álbum do evento
                </button>
            </template>
        </section>

        <section v-if="abaAtual === 'equipes'" class="flex flex-col gap-4">
            <div v-if="pode_lancar" class="adm-card p-4">
                <div class="grid gap-3 sm:grid-cols-[220px_1fr_auto]">
                    <CampoTexto
                        v-model="formEquipe.area"
                        label="Área"
                        placeholder="Decoração, som, recepção..."
                        :error="formEquipe.errors.area"
                    />
                    <div>
                        <label class="field-label" for="equipe-membros">
                            Membros escalados
                        </label>
                        <!--
                            Seleção múltipla: o `<select multiple>` nativo é
                            desconfortável (exige Ctrl+clique e não avisa disso)
                            e destoa do resto. Uma lista rolável de caixas de
                            seleção resolve os dois problemas.
                        -->
                        <div
                            id="equipe-membros"
                            class="mt-1 max-h-40 overflow-y-auto rounded-[10px] border border-border bg-card p-1"
                        >
                            <div
                                v-for="membro in membros"
                                :key="membro.value"
                                class="rounded-md px-2 py-1.5 text-sm transition-colors hover:bg-secondary"
                            >
                                <CheckboxField
                                    :model-value="
                                        formEquipe.membros.includes(
                                            Number(membro.value),
                                        )
                                    "
                                    :label="membro.label"
                                    @update:model-value="
                                        alternarMembroDaEquipe(
                                            Number(membro.value),
                                            $event,
                                        )
                                    "
                                />
                            </div>

                            <p
                                v-if="membros.length === 0"
                                class="px-2 py-3 text-center text-[12.5px] text-muted-foreground"
                            >
                                Nenhum membro disponível.
                            </p>
                        </div>
                        <InputError :message="formEquipe.errors.membros" />
                    </div>
                    <button
                        type="button"
                        :disabled="formEquipe.processing"
                        class="mb-0.5 self-end rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                        @click="salvarEquipe"
                    >
                        Criar equipe
                    </button>
                </div>
                <div class="mt-3">
                    <CampoArea
                        v-model="formEquipe.observacoes"
                        label="Observações"
                        :error="formEquipe.errors.observacoes"
                    />
                </div>
            </div>

            <div
                v-if="equipes.length === 0"
                class="adm-card p-12 text-center text-[13px] text-muted-foreground"
            >
                Nenhuma equipe montada para este evento.
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div
                    v-for="equipe in equipes"
                    :key="equipe.id"
                    class="adm-card flex flex-col gap-2 p-5"
                >
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="adm-title text-sm">{{ equipe.area }}</h3>
                        <MenuDeAcoes v-if="pode_lancar">
                            <ItemDeAcao
                                :icone="Trash2"
                                rotulo="Remover equipe"
                                destrutivo
                                @selecionar="
                                    excluirLinha(
                                        equipesRoutes.destroy.url({
                                            evento: evento.id,
                                            equipe: equipe.id,
                                        }),
                                        `A equipe de ${equipe.area} será removida.`,
                                    )
                                "
                            />
                        </MenuDeAcoes>
                    </div>

                    <p
                        v-if="equipe.observacoes"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        {{ equipe.observacoes }}
                    </p>

                    <ul class="mt-1 flex flex-wrap gap-1.5">
                        <li
                            v-for="membro in equipe.membros"
                            :key="membro.id"
                            class="rounded-full bg-secondary px-2.5 py-1 text-[11.5px]"
                        >
                            {{ membro.nome }}
                        </li>
                        <li
                            v-if="equipe.membros.length === 0"
                            class="text-[12px] text-muted-foreground"
                        >
                            Sem membros escalados.
                        </li>
                    </ul>
                </div>
            </div>
        </section>
    </div>

    <!-- Modal: detalhes do inscrito -->
    <Modal
        :open="inscritoAberto !== null"
        :title="inscritoAberto?.nome ?? ''"
        :eyebrow="evento.nome"
        max-width="lg"
        @close="inscritoAberto = null"
    >
        <div v-if="inscritoAberto" class="flex flex-col gap-4">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="field-label">Tipo</dt>
                    <dd>
                        {{ inscritoAberto.membro_id ? 'Membro' : 'Visitante' }}
                    </dd>
                </div>
                <div>
                    <dt class="field-label">Situação</dt>
                    <dd>
                        <StatusTag :tone="inscritoAberto.status_tom">
                            {{ inscritoAberto.status_rotulo }}
                        </StatusTag>
                    </dd>
                </div>
                <div>
                    <dt class="field-label">Telefone</dt>
                    <dd>
                        {{ formatarTelefone(inscritoAberto.telefone) || '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="field-label">Inscrição</dt>
                    <dd>
                        {{ formatarData(inscritoAberto.data_inscricao) }}
                        {{ inscritoAberto.pelo_link ? '(pelo link)' : '' }}
                    </dd>
                </div>
                <div>
                    <dt class="field-label">Valor pago</dt>
                    <dd>
                        {{ moeda(inscritoAberto.valor_pago) }}
                        <span
                            v-if="inscritoAberto.forma_pagamento"
                            class="text-muted-foreground"
                        >
                            · {{ inscritoAberto.forma_pagamento }}
                        </span>
                    </dd>
                </div>
                <div v-if="inscritoAberto.pagamento">
                    <dt class="field-label">Pagamento</dt>
                    <dd>
                        <StatusTag :tone="inscritoAberto.pagamento.status_tom">
                            {{ inscritoAberto.pagamento.status_rotulo }}
                        </StatusTag>
                        <span
                            v-if="inscritoAberto.pagamento.pago_em"
                            class="ml-1 text-muted-foreground"
                        >
                            {{ inscritoAberto.pagamento.pago_em }}
                        </span>
                    </dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="field-label">Entradas na portaria</dt>
                    <dd>
                        {{
                            inscritoAberto.entradas.length
                                ? inscritoAberto.entradas.join(', ')
                                : 'Nenhuma entrada registrada.'
                        }}
                    </dd>
                </div>
                <div v-if="inscritoAberto.observacoes" class="sm:col-span-2">
                    <dt class="field-label">Observações</dt>
                    <dd class="whitespace-pre-line">
                        {{ inscritoAberto.observacoes }}
                    </dd>
                </div>
            </dl>

            <form
                v-if="pode_reenviar && inscritoAberto.status === 'confirmada'"
                class="border-t border-[color:var(--border-soft)] pt-4"
                @submit.prevent="reenviarCredencial"
            >
                <CampoTexto
                    v-model="formCredencial.email"
                    label="E-mail para receber a credencial"
                    type="email"
                    :error="formCredencial.errors.email"
                />
            </form>
        </div>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="inscritoAberto = null"
            >
                Fechar
            </button>
            <button
                v-if="pode_reenviar && inscritoAberto?.status === 'confirmada'"
                type="button"
                :disabled="formCredencial.processing"
                class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                @click="reenviarCredencial"
            >
                <Send class="size-4" />
                {{
                    formCredencial.processing
                        ? 'Enviando...'
                        : 'Reenviar credencial'
                }}
            </button>
        </template>
    </Modal>

    <!-- Modal: nova inscrição -->
    <Modal
        :open="modalInscricao"
        title="Nova inscrição"
        :eyebrow="evento.nome"
        max-width="lg"
        @close="modalInscricao = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarInscricao">
            <CampoSelect
                v-model="formInscricao.membro_id"
                label="Membro"
                :opcoes="membros"
                rotulo-vazio="Não é membro (visitante)"
                :error="formInscricao.errors.membro_id"
            />

            <div
                v-if="!formInscricao.membro_id"
                class="grid gap-4 sm:grid-cols-2"
            >
                <CampoTexto
                    v-model="formInscricao.nome_visitante"
                    label="Nome do visitante"
                    :error="formInscricao.errors.nome_visitante"
                />
                <CampoTexto
                    v-model="formInscricao.telefone_visitante"
                    label="Telefone"
                    :error="formInscricao.errors.telefone_visitante"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="field-label" for="insc-data">Data</label>
                    <input
                        id="insc-data"
                        v-model="formInscricao.data_inscricao"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError
                        :message="formInscricao.errors.data_inscricao"
                    />
                </div>
                <div>
                    <label class="field-label" for="insc-valor">
                        Valor pago
                    </label>
                    <input
                        id="insc-valor"
                        v-model="formInscricao.valor_pago"
                        type="number"
                        step="0.01"
                        min="0"
                        class="field-input mt-1"
                    />
                    <InputError :message="formInscricao.errors.valor_pago" />
                </div>
                <CampoTexto
                    v-model="formInscricao.forma_pagamento"
                    label="Pagamento"
                    placeholder="PIX, dinheiro..."
                    :error="formInscricao.errors.forma_pagamento"
                />
            </div>

            <CampoSelect
                v-model="formInscricao.status"
                label="Situação"
                :opcoes="opcoes.status_inscricao"
                :rotulo-vazio="null"
                :error="formInscricao.errors.status"
            />

            <CampoArea
                v-model="formInscricao.observacoes"
                label="Observações"
                :error="formInscricao.errors.observacoes"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalInscricao = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formInscricao.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                @click="salvarInscricao"
            >
                {{ formInscricao.processing ? 'Salvando...' : 'Inscrever' }}
            </button>
        </template>
    </Modal>

    <EventoFormModal
        :open="modalEdicao"
        :evento="evento"
        :congregacoes="congregacoes"
        :departamentos="departamentos"
        :status="opcoes.status"
        @close="modalEdicao = false"
    />
</template>
