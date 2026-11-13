<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarRange,
    Church,
    FileText,
    Link2,
    Pencil,
    Plus,
    Repeat,
    Trash2,
    Users,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import RadioField from '@/components/RadioField.vue';
import StatCard from '@/components/StatCard.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import { SimpleSelect } from '@/components/ui/searchable-select';
import * as agendaResponsaveis from '@/routes/agenda/responsaveis';
import * as agendaSeries from '@/routes/agenda/series';
import * as calendarioRoutes from '@/routes/calendario';

type Programacao = {
    id: number;
    titulo: string;
    tipo: string;
    tipo_rotulo: string;
    cor: string;
    data_inicio: string;
    data_fim: string | null;
    hora_inicio: string | null;
    hora_fim: string | null;
    local: string | null;
    departamento_id: number | null;
    departamento_nome: string | null;
    evento_id: number | null;
    evento_nome: string | null;
    descricao: string | null;
    congregacao_id: number;
    serie_id: number | null;
    setor_id: number | null;
    setor_nome: string | null;
    visibilidade: string;
    responsaveis: { id: number; funcao: string; nome: string }[];
};

const props = defineProps<{
    programacoes: Programacao[];
    filtros: {
        ano: string;
        mes: string;
        visao: string;
        tipo: string;
        departamento_id: string;
        setor_id: string;
        semana: string;
        meus: string;
        congregacao_id: string;
    };
    periodo: {
        ano: number;
        mes: number;
        rotulo: string;
        semana_anterior: string;
        semana_seguinte: string;
    };
    setores: { value: string; label: string }[];
    membros: { value: string; label: string }[];
    funcoes: { value: string; label: string }[];
    series: {
        id: number;
        titulo: string;
        frequencia: string;
        dia_semana: number;
        hora_inicio: string | null;
    }[];
    congregacoes: OpcaoCongregacao[];
    departamentos: { value: string; label: string }[];
    eventos: { value: string; label: string }[];
    opcoes: { tipos: { value: string; label: string }[] };
    estatisticas: {
        no_periodo: number;
        cultos: number;
        eventos: number;
        ligadas_a_evento: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Calendário', href: '/calendario' }],
    },
});

const { pode } = usePermissoes();
const { confirmAction, confirmDelete, toastError } = useSwal();

const MESES = [
    'Janeiro',
    'Fevereiro',
    'Março',
    'Abril',
    'Maio',
    'Junho',
    'Julho',
    'Agosto',
    'Setembro',
    'Outubro',
    'Novembro',
    'Dezembro',
];

/**
 * Programações agrupadas por mês — é a forma como a liderança lê o calendário
 * anual, e a mesma estrutura serve à visão mensal (com um grupo só).
 */
const porMes = computed(() => {
    const grupos: Record<number, Programacao[]> = {};

    for (const programacao of props.programacoes) {
        const mes = Number(programacao.data_inicio.slice(5, 7));
        grupos[mes] ??= [];
        grupos[mes].push(programacao);
    }

    return Object.entries(grupos)
        .map(([mes, itens]) => ({ mes: Number(mes), itens }))
        .sort((a, b) => a.mes - b.mes);
});

function navegar(mudancas: Record<string, string>): void {
    router.get(
        calendarioRoutes.index.url(),
        { ...props.filtros, ...mudancas },
        { preserveState: true, preserveScroll: true },
    );
}

function definirCongregacao(valor: number | null): void {
    navegar({ congregacao_id: valor === null ? '' : String(valor) });
}

const urlDoPdf = computed(() =>
    calendarioRoutes.pdf.url({ query: { ano: props.filtros.ano } }),
);

// ---------------------------------------------------------------- Modal
const modalAberto = ref(false);
const emEdicao = ref<Programacao | null>(null);

const form = useForm({
    congregacao_id: null as number | null,
    titulo: '',
    tipo: 'culto',
    // `data` é nome reservado no useForm do Inertia v3.
    data_programacao: '',
    data_fim: null as string | null,
    hora_inicio: null as string | null,
    hora_fim: null as string | null,
    local: null as string | null,
    departamento_id: null as string | null,
    evento_id: null as string | null,
    descricao: null as string | null,
    cor: null as string | null,
    setor_id: null as string | null,
    visibilidade: 'publica' as string | null,
    alcance: 'esta',
});

function abrirNova(): void {
    emEdicao.value = null;
    form.reset();
    form.clearErrors();
    form.congregacao_id =
        props.filtros.congregacao_id === ''
            ? null
            : Number(props.filtros.congregacao_id);
    form.tipo = 'culto';
    form.data_programacao = new Date().toLocaleDateString('en-CA');
    modalAberto.value = true;
}

function abrirEdicao(programacao: Programacao): void {
    emEdicao.value = programacao;
    form.clearErrors();
    form.congregacao_id = programacao.congregacao_id;
    form.titulo = programacao.titulo;
    form.tipo = programacao.tipo;
    form.data_programacao = programacao.data_inicio;
    form.data_fim = programacao.data_fim;
    form.hora_inicio = programacao.hora_inicio?.slice(0, 5) ?? null;
    form.hora_fim = programacao.hora_fim?.slice(0, 5) ?? null;
    form.local = programacao.local;
    form.departamento_id =
        programacao.departamento_id === null
            ? null
            : String(programacao.departamento_id);
    form.evento_id =
        programacao.evento_id === null ? null : String(programacao.evento_id);
    form.descricao = programacao.descricao;
    form.cor = programacao.cor;
    form.setor_id =
        programacao.setor_id === null ? null : String(programacao.setor_id);
    form.visibilidade = programacao.visibilidade;
    form.alcance = 'esta';
    modalAberto.value = true;
}

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onSuccess: () => {
            modalAberto.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (emEdicao.value) {
        form.put(calendarioRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(calendarioRoutes.store.url(), opcoes);
    }
}

async function excluir(programacao: Programacao): Promise<void> {
    if (programacao.serie_id !== null) {
        const proximas = await confirmAction(
            'Remover as próximas também?',
            'Confirme para tirar esta data e as seguintes. Cancele para escolher só esta.',
            'Esta e as próximas',
        );

        if (proximas) {
            router.delete(
                calendarioRoutes.destroy.url(programacao.id, {
                    query: { alcance: 'proximas' },
                }),
                { preserveScroll: true },
            );

            return;
        }
    }

    void confirmDelete(
        `A programação "${programacao.titulo}" será removida do calendário.`,
        calendarioRoutes.destroy.url(programacao.id),
        { preserveState: true },
    );
}

// ---------------------------------------------------------- Responsáveis
const emEscala = ref<Programacao | null>(null);
const formEscala = useForm({
    funcao: 'pregador' as string | null,
    membro_id: null as string | null,
    nome_livre: null as string | null,
});

const escalaAtual = computed(
    () => props.programacoes.find((p) => p.id === emEscala.value?.id) ?? null,
);

function adicionarResponsavel(): void {
    if (!emEscala.value) {
        return;
    }

    formEscala.post(agendaResponsaveis.store.url(emEscala.value.id), {
        preserveScroll: true,
        onError: () => toastError('Escolha um membro ou escreva um nome.'),
        onSuccess: () => formEscala.reset('membro_id', 'nome_livre'),
    });
}

function removerResponsavel(id: number): void {
    if (emEscala.value) {
        router.delete(
            agendaResponsaveis.destroy.url({
                programacao: emEscala.value.id,
                responsavel: id,
            }),
            { preserveScroll: true },
        );
    }
}

// ------------------------------------------------------------ Visibilidade
// A mesma lista na programação avulsa e na série: o rótulo da pública avisa que ela
// vai para o site, não só para quem está no sistema.
const OPCOES_DE_VISIBILIDADE = [
    { value: 'publica', label: 'Pública (igreja e site)' },
    { value: 'lideranca', label: 'Só a liderança' },
    { value: 'interna', label: 'Interna (aparece como Reservado)' },
] as const;

function dicaDeVisibilidade(valor: string | null): string | undefined {
    return valor === 'publica'
        ? 'Aparece na agenda do site da igreja.'
        : undefined;
}

// ----------------------------------------------------------------- Séries
const modalSerie = ref(false);
const DIAS = [
    'Domingo',
    'Segunda',
    'Terça',
    'Quarta',
    'Quinta',
    'Sexta',
    'Sábado',
];
const opcoesDeDia = DIAS.map((label, i) => ({ value: String(i), label }));

const formSerie = useForm({
    congregacao_id: null as number | null,
    titulo: '',
    tipo: 'culto' as string | null,
    frequencia: 'semanal' as string | null,
    dia_semana: '0' as string | null,
    semana_do_mes: null as string | null,
    hora_inicio: null as string | null,
    hora_fim: null as string | null,
    local: null as string | null,
    setor_id: null as string | null,
    visibilidade: 'publica' as string | null,
    inicio: new Date().toLocaleDateString('en-CA') as string | null,
});

function salvarSerie(): void {
    formSerie.post(agendaSeries.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modalSerie.value = false;
            formSerie.reset();
        },
    });
}

function encerrarSerie(id: number): void {
    void confirmDelete(
        'As próximas datas saem da agenda. O que já aconteceu fica.',
        agendaSeries.encerrar.url(id),
        { preserveState: true },
    );
}

/** Os meses viram opções 1..12 — o valor viaja como string na querystring. */
const opcoesDeMes = computed(() =>
    MESES.map((nome, i) => ({ value: String(i + 1), label: nome })),
);
</script>

<template>
    <Head title="Calendário" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Calendário "
            title-accent="anual"
            description="Cultos, eventos, reuniões e ensaios da igreja — com a programação pronta para imprimir e distribuir à liderança."
        >
            <template #actions>
                <a
                    :href="urlDoPdf"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <FileText class="size-4" />
                    Programação em PDF
                </a>
                <button
                    v-if="pode('agenda.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                    @click="modalSerie = true"
                >
                    <Repeat class="size-4" />
                    Cultos recorrentes
                </button>
                <button
                    v-if="pode('calendario.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirNova"
                >
                    <Plus class="size-4" />
                    Nova programação
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="No período"
                :value="String(estatisticas.no_periodo)"
                :icon="CalendarDays"
                tone="primary"
                :footer="periodo.rotulo"
            />
            <StatCard
                label="Cultos"
                :value="String(estatisticas.cultos)"
                :icon="Church"
                tone="info"
            />
            <StatCard
                label="Eventos"
                :value="String(estatisticas.eventos)"
                :icon="CalendarRange"
                tone="purple"
            />
            <StatCard
                label="Ligadas a um evento"
                :value="String(estatisticas.ligadas_a_evento)"
                :icon="Link2"
                tone="success"
                footer="Aparecem no calendário automaticamente"
            />
        </div>

        <!-- Filtros e navegação -->
        <section
            class="adm-card flex flex-col gap-3 p-4 xl:flex-row xl:items-center"
        >
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="navegar({ ano: String(periodo.ano - 1) })"
                >
                    ‹
                </button>
                <span class="adm-title min-w-[150px] text-center text-sm">
                    {{ periodo.rotulo }}
                </span>
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="navegar({ ano: String(periodo.ano + 1) })"
                >
                    ›
                </button>
            </div>

            <div class="flex items-center gap-2">
                <button
                    v-for="visao in [
                        { valor: 'ano', rotulo: 'Ano' },
                        { valor: 'mes', rotulo: 'Mês' },
                        { valor: 'semana', rotulo: 'Semana' },
                    ]"
                    :key="visao.valor"
                    type="button"
                    class="rounded-[10px] px-3 py-2 text-[13px] font-medium transition-colors"
                    :class="
                        filtros.visao === visao.valor
                            ? 'bg-primary text-primary-foreground'
                            : 'border border-border text-muted-foreground hover:bg-secondary'
                    "
                    @click="navegar({ visao: visao.valor })"
                >
                    {{ visao.rotulo }}
                </button>
            </div>

            <div
                v-if="filtros.visao === 'semana'"
                class="flex items-center gap-2"
            >
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2 text-[13px]"
                    aria-label="Semana anterior"
                    @click="navegar({ semana: periodo.semana_anterior })"
                >
                    ‹
                </button>
                <span class="text-[13px] font-medium">{{
                    periodo.rotulo
                }}</span>
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2 text-[13px]"
                    aria-label="Semana seguinte"
                    @click="navegar({ semana: periodo.semana_seguinte })"
                >
                    ›
                </button>
            </div>

            <div class="xl:w-44">
                <SimpleSelect
                    :model-value="filtros.setor_id"
                    :options="[...setores]"
                    allow-empty
                    empty-label="Todos os setores"
                    placeholder="Todos os setores"
                    @update:model-value="navegar({ setor_id: $event })"
                />
            </div>

            <button
                type="button"
                class="rounded-[10px] px-3 py-2 text-[13px] font-medium"
                :class="
                    filtros.meus === '1'
                        ? 'bg-primary text-primary-foreground'
                        : 'border border-border text-muted-foreground'
                "
                @click="navegar({ meus: filtros.meus === '1' ? '' : '1' })"
            >
                Só os meus
            </button>

            <div v-if="filtros.visao === 'mes'" class="xl:w-40">
                <SimpleSelect
                    :model-value="String(filtros.mes)"
                    :options="opcoesDeMes"
                    @update:model-value="navegar({ mes: $event })"
                />
            </div>

            <div class="xl:w-40">
                <SimpleSelect
                    :model-value="filtros.tipo"
                    :options="[...opcoes.tipos]"
                    allow-empty
                    empty-label="Todos os tipos"
                    placeholder="Todos os tipos"
                    @update:model-value="navegar({ tipo: $event })"
                />
            </div>

            <div class="xl:w-48">
                <SimpleSelect
                    :model-value="filtros.departamento_id"
                    :options="[...departamentos]"
                    allow-empty
                    empty-label="Todos os departamentos"
                    placeholder="Todos os departamentos"
                    @update:model-value="navegar({ departamento_id: $event })"
                />
            </div>

            <div class="xl:ml-auto xl:w-52">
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
        </section>

        <!-- Agenda -->
        <div v-if="programacoes.length === 0" class="adm-card p-14 text-center">
            <CalendarDays
                class="mx-auto mb-3 size-8 text-muted-foreground/40"
            />
            <p class="font-medium">Nenhuma programação no período</p>
            <p class="mt-1 text-[13px] text-muted-foreground">
                Ajuste os filtros ou cadastre a primeira programação.
            </p>
        </div>

        <section v-for="grupo in porMes" :key="grupo.mes" class="adm-card p-5">
            <h2 class="adm-eyebrow mb-3">{{ MESES[grupo.mes - 1] }}</h2>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="programacao in grupo.itens"
                    :key="programacao.id"
                    class="flex items-start gap-3 rounded-[10px] border border-border p-3"
                >
                    <span
                        class="mt-1 size-2.5 shrink-0 rounded-full"
                        :style="{ backgroundColor: programacao.cor }"
                        aria-hidden="true"
                    />

                    <div class="flex min-w-0 flex-1 flex-col">
                        <div class="flex flex-wrap items-baseline gap-2">
                            <span
                                class="font-mono text-[11px] text-muted-foreground"
                            >
                                {{
                                    formatarData(programacao.data_inicio).slice(
                                        0,
                                        5,
                                    )
                                }}
                                <template v-if="programacao.data_fim">
                                    –
                                    {{
                                        formatarData(
                                            programacao.data_fim,
                                        ).slice(0, 5)
                                    }}
                                </template>
                            </span>
                            <span class="text-[13px] font-medium">
                                {{ programacao.titulo }}
                            </span>
                            <span
                                v-if="programacao.hora_inicio"
                                class="font-mono text-[11px] text-muted-foreground"
                            >
                                {{ programacao.hora_inicio.slice(0, 5) }}
                            </span>
                        </div>

                        <span class="text-[12px] text-muted-foreground">
                            {{ programacao.tipo_rotulo }}
                            <template v-if="programacao.local">
                                · {{ programacao.local }}
                            </template>
                            <template v-if="programacao.departamento_nome">
                                · {{ programacao.departamento_nome }}
                            </template>
                            <template v-if="programacao.evento_nome">
                                · evento: {{ programacao.evento_nome }}
                            </template>
                            <template v-if="programacao.setor_nome">
                                · {{ programacao.setor_nome }}
                            </template>
                        </span>
                        <span
                            v-if="programacao.responsaveis.length > 0"
                            class="text-[12px] text-muted-foreground"
                        >
                            {{
                                programacao.responsaveis
                                    .map((r) => `${r.funcao}: ${r.nome}`)
                                    .join(' · ')
                            }}
                        </span>
                    </div>

                    <div
                        v-if="
                            pode('calendario.editar') ||
                            pode('calendario.deletar')
                        "
                        class="shrink-0"
                    >
                        <MenuDeAcoes>
                            <ItemDeAcao
                                v-if="pode('agenda.editar')"
                                :icone="Users"
                                rotulo="Responsáveis"
                                @selecionar="emEscala = programacao"
                            />
                            <ItemDeAcao
                                v-if="pode('calendario.editar')"
                                :icone="Pencil"
                                rotulo="Editar programação"
                                @selecionar="abrirEdicao(programacao)"
                            />
                            <ItemDeAcao
                                v-if="pode('calendario.deletar')"
                                :icone="Trash2"
                                rotulo="Remover programação"
                                destrutivo
                                @selecionar="excluir(programacao)"
                            />
                        </MenuDeAcoes>
                    </div>
                </li>
            </ul>
        </section>
    </div>

    <Modal
        :open="emEscala !== null"
        title="Responsáveis"
        :eyebrow="emEscala?.titulo"
        @close="emEscala = null"
    >
        <div class="flex flex-col gap-4">
            <ul class="flex flex-col gap-2 text-sm">
                <li
                    v-for="responsavel in escalaAtual?.responsaveis ?? []"
                    :key="responsavel.id"
                    class="flex items-center justify-between gap-2"
                >
                    <span
                        >{{ responsavel.funcao }}: {{ responsavel.nome }}</span
                    >
                    <button
                        type="button"
                        class="text-destructive"
                        aria-label="Remover responsável"
                        @click="removerResponsavel(responsavel.id)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </li>
            </ul>
            <CampoSelect
                v-model="formEscala.funcao"
                label="Função"
                :opcoes="funcoes"
                :rotulo-vazio="null"
            />
            <CampoSelect
                v-model="formEscala.membro_id"
                label="Membro"
                :opcoes="membros"
                rotulo-vazio="Ninguém da lista"
            />
            <CampoTexto
                v-if="!formEscala.membro_id"
                v-model="formEscala.nome_livre"
                label="Ou convidado de fora"
                :error="formEscala.errors.nome_livre"
            />
            <button
                type="button"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                @click="adicionarResponsavel"
            >
                Adicionar
            </button>
        </div>
    </Modal>

    <Modal
        :open="modalSerie"
        title="Cultos recorrentes"
        eyebrow="Agenda"
        max-width="2xl"
        @close="modalSerie = false"
    >
        <div class="flex flex-col gap-4">
            <ul v-if="series.length > 0" class="flex flex-col gap-2 text-sm">
                <li
                    v-for="serie in series"
                    :key="serie.id"
                    class="flex items-center justify-between gap-2"
                >
                    <span>
                        {{ serie.titulo }} · {{ DIAS[serie.dia_semana] }}
                        {{ serie.hora_inicio?.slice(0, 5) }}
                    </span>
                    <button
                        v-if="pode('agenda.editar')"
                        type="button"
                        class="text-xs font-medium text-destructive"
                        @click="encerrarSerie(serie.id)"
                    >
                        Encerrar
                    </button>
                </li>
            </ul>

            <form
                class="grid gap-4 sm:grid-cols-2"
                @submit.prevent="salvarSerie"
            >
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="formSerie.titulo"
                        label="Título"
                        placeholder="Culto de domingo à noite"
                        :error="formSerie.errors.titulo"
                    />
                </div>
                <div>
                    <label class="field-label">Congregação</label>
                    <CongregacaoSelect
                        v-model="formSerie.congregacao_id"
                        :congregacoes="congregacoes"
                    />
                    <InputError :message="formSerie.errors.congregacao_id" />
                </div>
                <CampoSelect
                    v-model="formSerie.tipo"
                    label="Tipo"
                    :opcoes="opcoes.tipos"
                    :rotulo-vazio="null"
                />
                <CampoSelect
                    v-model="formSerie.frequencia"
                    label="Repete"
                    :opcoes="[
                        { value: 'semanal', label: 'Toda semana' },
                        { value: 'quinzenal', label: 'A cada 15 dias' },
                        { value: 'mensal', label: 'Uma vez por mês' },
                    ]"
                    :rotulo-vazio="null"
                />
                <CampoSelect
                    v-model="formSerie.dia_semana"
                    label="Dia"
                    :opcoes="opcoesDeDia"
                    :rotulo-vazio="null"
                />
                <CampoSelect
                    v-if="formSerie.frequencia === 'mensal'"
                    v-model="formSerie.semana_do_mes"
                    label="Qual semana"
                    :opcoes="[
                        { value: '1', label: 'Primeira' },
                        { value: '2', label: 'Segunda' },
                        { value: '3', label: 'Terceira' },
                        { value: '4', label: 'Quarta' },
                        { value: '5', label: 'Quinta' },
                    ]"
                    :error="formSerie.errors.semana_do_mes"
                />
                <CampoTexto
                    v-model="formSerie.hora_inicio"
                    label="Início"
                    type="time"
                    :error="formSerie.errors.hora_inicio"
                />
                <CampoTexto
                    v-model="formSerie.hora_fim"
                    label="Fim"
                    type="time"
                    :error="formSerie.errors.hora_fim"
                />
                <CampoSelect
                    v-model="formSerie.setor_id"
                    label="Setor"
                    :opcoes="setores"
                    rotulo-vazio="Nenhum"
                />
                <CampoSelect
                    v-model="formSerie.visibilidade"
                    label="Quem vê"
                    :opcoes="OPCOES_DE_VISIBILIDADE"
                    :rotulo-vazio="null"
                    :dica="dicaDeVisibilidade(formSerie.visibilidade)"
                    :error="formSerie.errors.visibilidade"
                />
                <CampoData
                    v-model="formSerie.inicio"
                    label="Começa em"
                    :error="formSerie.errors.inicio"
                />
                <button
                    type="submit"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                    :disabled="formSerie.processing"
                >
                    Criar série
                </button>
            </form>
        </div>
    </Modal>

    <Modal
        :open="modalAberto"
        :title="emEdicao ? 'Editar programação' : 'Nova programação'"
        eyebrow="Calendário anual"
        max-width="2xl"
        @close="modalAberto = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.titulo"
                label="Título"
                placeholder="Culto de Ação de Graças"
                :error="form.errors.titulo"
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
                <CampoSelect
                    v-model="form.tipo"
                    label="Tipo"
                    :opcoes="opcoes.tipos"
                    :rotulo-vazio="null"
                    :error="form.errors.tipo"
                />
                <div>
                    <label class="field-label" for="prog-cor">Cor</label>
                    <input
                        id="prog-cor"
                        v-model="form.cor"
                        type="color"
                        class="field-input mt-1 h-[38px] p-1"
                    />
                    <InputError :message="form.errors.cor" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-4">
                <div>
                    <label class="field-label" for="prog-data">Data</label>
                    <input
                        id="prog-data"
                        v-model="form.data_programacao"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.data_programacao" />
                </div>
                <div>
                    <label class="field-label" for="prog-data-fim">
                        Término
                    </label>
                    <input
                        id="prog-data-fim"
                        v-model="form.data_fim"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.data_fim" />
                </div>
                <div>
                    <label class="field-label" for="prog-hora">Início</label>
                    <input
                        id="prog-hora"
                        v-model="form.hora_inicio"
                        type="time"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.hora_inicio" />
                </div>
                <div>
                    <label class="field-label" for="prog-hora-fim">Fim</label>
                    <input
                        id="prog-hora-fim"
                        v-model="form.hora_fim"
                        type="time"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.hora_fim" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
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
                <CampoSelect
                    v-model="form.evento_id"
                    label="Evento vinculado"
                    :opcoes="eventos"
                    rotulo-vazio="Nenhum"
                    :error="form.errors.evento_id"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoSelect
                    v-model="form.setor_id"
                    label="Setor reservado"
                    :opcoes="setores"
                    rotulo-vazio="Nenhum"
                    :error="form.errors.setor_id"
                />
                <CampoSelect
                    v-model="form.visibilidade"
                    label="Quem vê"
                    :opcoes="OPCOES_DE_VISIBILIDADE"
                    :rotulo-vazio="null"
                    :dica="dicaDeVisibilidade(form.visibilidade)"
                    :error="form.errors.visibilidade"
                />
            </div>

            <CampoArea
                v-model="form.descricao"
                label="Descrição"
                :error="form.errors.descricao"
            />

            <RadioField
                v-if="emEdicao?.serie_id"
                v-model="form.alcance"
                :options="[
                    { value: 'esta', label: 'Só esta data' },
                    { value: 'proximas', label: 'Esta e as próximas' },
                ]"
                orientation="horizontal"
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
                {{ form.processing ? 'Salvando...' : 'Salvar' }}
            </button>
        </template>
    </Modal>
</template>
