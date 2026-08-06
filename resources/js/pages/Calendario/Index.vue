<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarRange,
    Church,
    FileText,
    Link2,
    Plus,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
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
};

const props = defineProps<{
    programacoes: Programacao[];
    filtros: {
        ano: string;
        mes: string;
        visao: string;
        tipo: string;
        departamento_id: string;
        congregacao_id: string;
    };
    periodo: { ano: number; mes: number; rotulo: string };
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
const { confirmDelete, toastError } = useSwal();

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
    form.data_programacao = new Date().toISOString().slice(0, 10);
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

function excluir(programacao: Programacao): void {
    void confirmDelete(
        `A programação "${programacao.titulo}" será removida do calendário.`,
        calendarioRoutes.destroy.url(programacao.id),
        { preserveState: true },
    );
}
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

            <select
                v-if="filtros.visao === 'mes'"
                :value="filtros.mes"
                class="field-input xl:w-40"
                @change="
                    navegar({
                        mes: ($event.target as HTMLSelectElement).value,
                    })
                "
            >
                <option v-for="(nome, i) in MESES" :key="nome" :value="i + 1">
                    {{ nome }}
                </option>
            </select>

            <select
                :value="filtros.tipo"
                class="field-input xl:w-40"
                @change="
                    navegar({
                        tipo: ($event.target as HTMLSelectElement).value,
                    })
                "
            >
                <option value="">Todos os tipos</option>
                <option
                    v-for="tipo in opcoes.tipos"
                    :key="tipo.value"
                    :value="tipo.value"
                >
                    {{ tipo.label }}
                </option>
            </select>

            <select
                :value="filtros.departamento_id"
                class="field-input xl:w-48"
                @change="
                    navegar({
                        departamento_id: ($event.target as HTMLSelectElement)
                            .value,
                    })
                "
            >
                <option value="">Todos os departamentos</option>
                <option
                    v-for="departamento in departamentos"
                    :key="departamento.value"
                    :value="departamento.value"
                >
                    {{ departamento.label }}
                </option>
            </select>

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
                        </span>
                    </div>

                    <div class="flex shrink-0 items-center gap-1">
                        <button
                            v-if="pode('calendario.editar')"
                            type="button"
                            class="text-[12px] font-medium text-primary"
                            @click="abrirEdicao(programacao)"
                        >
                            Editar
                        </button>
                        <button
                            v-if="pode('calendario.deletar')"
                            type="button"
                            title="Remover"
                            class="grid size-7 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                            @click="excluir(programacao)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                </li>
            </ul>
        </section>
    </div>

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
                {{ form.processing ? 'Salvando...' : 'Salvar' }}
            </button>
        </template>
    </Modal>
</template>
