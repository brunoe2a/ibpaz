<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChefHat,
    ChevronLeft,
    ChevronRight,
    CircleAlert,
    FileText,
    Pencil,
    Plus,
    Trash2,
    UtensilsCrossed,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import InputError from '@/components/InputError.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as cozinhaRoutes from '@/routes/cozinha';

type IntegranteDaEquipe = {
    membro_id: number;
    nome: string | null;
    funcao: string | null;
};

type Escala = {
    id: number;
    congregacao_id: number;
    data: string;
    turno: string;
    turno_rotulo: string;
    turno_tom: string;
    departamento_id: number | null;
    departamento_nome: string | null;
    membro_responsavel_id: number | null;
    membro_responsavel_nome: string | null;
    cardapio: string | null;
    observacoes: string | null;
    status: string;
    status_rotulo: string;
    status_tom: string;
    tem_responsavel: boolean;
    equipe: IntegranteDaEquipe[];
};

const props = defineProps<{
    mes: {
        ano: number;
        mes: number;
        rotulo: string;
        anterior: string;
        proximo: string;
    };
    domingos: string[];
    escalas: Escala[];
    filtros: { congregacao_id: string; mes: string };
    congregacoes: OpcaoCongregacao[];
    departamentos: { value: string; label: string }[];
    membros: { value: string; label: string }[];
    opcoes: {
        turnos: { value: string; label: string }[];
        status: { value: string; label: string }[];
    };
    estatisticas: {
        no_mes: number;
        sem_responsavel: number;
        realizadas: number;
        proxima: { data: string; turno: string; responsavel: string } | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Cozinha', href: '/cozinha' }],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

/** Escala de um dia e turno, se existir. */
function escalaDe(data: string, turno: string): Escala | undefined {
    return props.escalas.find((e) => e.data === data && e.turno === turno);
}

/**
 * Dias avulsos abertos nesta visita à tela.
 *
 * Um dia sem escala nenhuma não tem o que ser guardado no banco — ele só
 * precisa existir na grade até alguém escalar alguém nele. Quando a escala é
 * criada, o dia passa a vir do servidor sozinho.
 */
const diasExtras = ref<string[]>([]);

/**
 * A grade do mês: os domingos, mais todo dia que já tem escala, mais os dias
 * avulsos abertos agora — em ordem.
 *
 * Antes a grade era só de domingos e o resto ia para uma lista solta no fim da
 * página. Mas a cozinha da igreja também serve em sábado de evento, na semana
 * santa e na virada do ano; esses dias são escala de verdade e merecem o mesmo
 * cartão.
 */
const diasDaGrade = computed(() => {
    const dias = new Set<string>([
        ...props.domingos,
        ...props.escalas.map((e) => e.data),
        ...diasExtras.value,
    ]);

    return [...dias].sort();
});

/** Rótulo do cartão: "Domingo, 10/08" — o dia da semana orienta a leitura. */
function rotuloDoDia(data: string): string {
    const [ano, mes, dia] = data.split('-').map(Number);
    // Construído campo a campo de propósito: `new Date('2026-08-10')` é lido
    // como UTC e, no fuso de Cuiabá, voltaria um dia.
    const semana = new Date(ano, mes - 1, dia).toLocaleDateString('pt-BR', {
        weekday: 'long',
    });

    return `${semana.charAt(0).toUpperCase()}${semana.slice(1)}, ${String(dia).padStart(2, '0')}/${String(mes).padStart(2, '0')}`;
}

function ehDomingo(data: string): boolean {
    return props.domingos.includes(data);
}

// ------------------------------------------------ Dia personalizado
const novoDia = ref('');

/**
 * Abre um dia que não é domingo na grade do mês.
 *
 * O dia só é aceito dentro do mês exibido: escalar 12/09 enquanto se olha
 * agosto criaria uma escala invisível na própria tela que a criou.
 */
function adicionarDia(): void {
    const data = novoDia.value;

    if (data === '') {
        return;
    }

    // `filtros.mes` chega como "2026-08" — o prefixo da própria data ISO.
    if (!data.startsWith(props.filtros.mes)) {
        toastError('Escolha um dia dentro do mês que está sendo exibido.');

        return;
    }

    if (!diasDaGrade.value.includes(data)) {
        diasExtras.value.push(data);
    }

    novoDia.value = '';
}

function navegarPara(mes: string): void {
    router.get(
        cozinhaRoutes.index.url(),
        { mes, congregacao_id: props.filtros.congregacao_id },
        { preserveState: true, preserveScroll: true },
    );
}

function definirCongregacao(valor: number | null): void {
    router.get(
        cozinhaRoutes.index.url(),
        {
            mes: props.filtros.mes,
            congregacao_id: valor === null ? '' : String(valor),
        },
        { preserveState: true, preserveScroll: true },
    );
}

const urlDoPdf = computed(() =>
    cozinhaRoutes.pdf.url({
        query: {
            mes: props.filtros.mes,
            congregacao_id: props.filtros.congregacao_id,
        },
    }),
);

// ---------------------------------------------------------------- Modal
const modalAberto = ref(false);
const emEdicao = ref<Escala | null>(null);
const carregandoSugestao = ref(false);

// `data` e nome reservado no useForm do Inertia v3 — o campo viaja como
// `data_escala` e o EscalaRefeicaoRequest o traduz de volta.
const form = useForm({
    congregacao_id: null as number | null,
    data_escala: '',
    turno: 'manha',
    departamento_id: null as string | null,
    membro_responsavel_id: null as string | null,
    cardapio: null as string | null,
    observacoes: null as string | null,
    status: 'planejada',
    equipe: [] as { membro_id: number; funcao: string | null }[],
});

const tituloModal = computed(() =>
    emEdicao.value ? 'Editar escala' : 'Nova escala',
);

function nomeDoMembro(id: number): string {
    return (
        props.membros.find((m) => m.value === String(id))?.label ??
        `Membro #${id}`
    );
}

function abrirNova(data: string, turno: string): void {
    emEdicao.value = null;
    form.reset();
    form.clearErrors();
    form.congregacao_id =
        props.filtros.congregacao_id === ''
            ? null
            : Number(props.filtros.congregacao_id);
    form.data_escala = data;
    form.turno = turno;
    form.status = 'planejada';
    form.equipe = [];
    modalAberto.value = true;
}

function abrirEdicao(escala: Escala): void {
    emEdicao.value = escala;
    form.clearErrors();
    form.congregacao_id = escala.congregacao_id;
    form.data_escala = escala.data;
    form.turno = escala.turno;
    form.departamento_id =
        escala.departamento_id === null ? null : String(escala.departamento_id);
    form.membro_responsavel_id =
        escala.membro_responsavel_id === null
            ? null
            : String(escala.membro_responsavel_id);
    form.cardapio = escala.cardapio;
    form.observacoes = escala.observacoes;
    form.status = escala.status;
    form.equipe = escala.equipe.map((i) => ({
        membro_id: i.membro_id,
        funcao: i.funcao,
    }));
    modalAberto.value = true;
}

/** Puxa os participantes do departamento responsável para a equipe. */
async function sugerirEquipe(): Promise<void> {
    if (!form.departamento_id) {
        return;
    }

    carregandoSugestao.value = true;

    try {
        const resposta = await fetch(
            cozinhaRoutes.sugestaoEquipe.url(Number(form.departamento_id)),
            { headers: { Accept: 'application/json' } },
        );

        if (!resposta.ok) {
            throw new Error('falha');
        }

        const dados = (await resposta.json()) as {
            membros: { membro_id: number; funcao: string | null }[];
        };

        const jaNaEquipe = new Set(form.equipe.map((i) => i.membro_id));

        for (const membro of dados.membros) {
            if (!jaNaEquipe.has(membro.membro_id)) {
                form.equipe.push({
                    membro_id: membro.membro_id,
                    funcao: membro.funcao,
                });
            }
        }
    } catch {
        toastError('Não foi possível buscar a equipe do departamento.');
    } finally {
        carregandoSugestao.value = false;
    }
}

const membroParaAdicionar = ref<string>('');

function adicionarMembro(): void {
    const id = Number(membroParaAdicionar.value);

    if (!id || form.equipe.some((i) => i.membro_id === id)) {
        return;
    }

    form.equipe.push({ membro_id: id, funcao: null });
    membroParaAdicionar.value = '';
}

function removerMembro(indice: number): void {
    form.equipe.splice(indice, 1);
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
        form.put(cozinhaRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(cozinhaRoutes.store.url(), opcoes);
    }
}

function excluir(escala: Escala): void {
    void confirmDelete(
        `A escala de ${formatarData(escala.data)} (${escala.turno_rotulo}) será removida.`,
        cozinhaRoutes.destroy.url(escala.id),
        { preserveState: true },
    );
}
</script>

<template>
    <Head title="Cozinha" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Escala da "
            title-accent="cozinha"
            description="Quem serve em cada turno de domingo — com equipe, cardápio e a escala do mês pronta para imprimir."
        >
            <template #actions>
                <a
                    :href="urlDoPdf"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <FileText class="size-4" />
                    Escala do mês (PDF)
                </a>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Escalas no mês"
                :value="String(estatisticas.no_mes)"
                :icon="CalendarDays"
                tone="primary"
            />
            <StatCard
                label="Sem responsável"
                :value="String(estatisticas.sem_responsavel)"
                :icon="CircleAlert"
                :tone="estatisticas.sem_responsavel > 0 ? 'warning' : 'success'"
                :footer="
                    estatisticas.sem_responsavel > 0
                        ? 'Turnos que precisam de alguém'
                        : 'Todos os turnos com responsável'
                "
            />
            <StatCard
                label="Realizadas"
                :value="String(estatisticas.realizadas)"
                :icon="UtensilsCrossed"
                tone="success"
            />
            <StatCard
                label="Próxima escala"
                :value="estatisticas.proxima?.data ?? '—'"
                :icon="ChefHat"
                tone="info"
                :footer="
                    estatisticas.proxima
                        ? `${estatisticas.proxima.turno} · ${estatisticas.proxima.responsavel}`
                        : 'Nenhuma escala futura no mês'
                "
            />
        </div>

        <!-- Navegação do mês -->
        <section
            class="adm-card flex flex-col gap-3 p-4 sm:flex-row sm:items-center"
        >
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-[10px] border border-border text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="navegarPara(mes.anterior)"
                >
                    <ChevronLeft class="size-4" />
                </button>
                <span class="adm-title min-w-[180px] text-center text-sm">
                    {{ mes.rotulo }}
                </span>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-[10px] border border-border text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="navegarPara(mes.proximo)"
                >
                    <ChevronRight class="size-4" />
                </button>
            </div>

            <div class="sm:ml-auto sm:w-64">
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

        <!-- Adicionar um dia que não é domingo -->
        <section
            v-if="pode('cozinha.cadastrar')"
            class="adm-card flex flex-wrap items-end gap-3 p-4"
        >
            <div>
                <label class="field-label" for="cozinha-novo-dia">
                    Escalar em outro dia
                </label>
                <input
                    id="cozinha-novo-dia"
                    v-model="novoDia"
                    type="date"
                    :min="`${filtros.mes}-01`"
                    class="field-input mt-1 w-52"
                />
            </div>
            <button
                type="button"
                :disabled="novoDia === ''"
                class="mb-0.5 inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground disabled:opacity-60"
                @click="adicionarDia"
            >
                <Plus class="size-4" />
                Abrir dia
            </button>
            <p class="mb-2.5 text-[12px] text-muted-foreground">
                Sábado de evento, semana santa, virada do ano — a cozinha também
                serve fora de domingo.
            </p>
        </section>

        <!-- Grade do mês -->
        <div class="grid gap-4 sm:grid-cols-2">
            <section v-for="dia in diasDaGrade" :key="dia" class="adm-card p-5">
                <div class="mb-4 flex items-center gap-2">
                    <CalendarDays
                        class="size-4"
                        :class="
                            ehDomingo(dia) ? 'text-primary' : 'text-warning'
                        "
                    />
                    <h2 class="adm-title text-sm">
                        {{ rotuloDoDia(dia) }}
                    </h2>
                    <StatusTag v-if="!ehDomingo(dia)" tone="warning">
                        Dia extra
                    </StatusTag>
                </div>

                <div class="flex flex-col gap-3">
                    <div
                        v-for="turno in opcoes.turnos"
                        :key="turno.value"
                        class="rounded-[10px] border border-border p-3"
                    >
                        <template v-if="escalaDe(dia, turno.value)">
                            <div
                                v-for="escala in [escalaDe(dia, turno.value)!]"
                                :key="escala.id"
                            >
                                <div
                                    class="mb-2 flex flex-wrap items-center gap-2"
                                >
                                    <StatusTag :tone="escala.turno_tom">
                                        {{ turno.label }}
                                    </StatusTag>
                                    <StatusTag :tone="escala.status_tom">
                                        {{ escala.status_rotulo }}
                                    </StatusTag>
                                    <div
                                        v-if="
                                            pode('cozinha.editar') ||
                                            pode('cozinha.deletar')
                                        "
                                        class="ml-auto"
                                    >
                                        <MenuDeAcoes>
                                            <ItemDeAcao
                                                v-if="pode('cozinha.editar')"
                                                :icone="Pencil"
                                                rotulo="Editar escala"
                                                @selecionar="
                                                    abrirEdicao(escala)
                                                "
                                            />
                                            <ItemDeAcao
                                                v-if="pode('cozinha.deletar')"
                                                :icone="Trash2"
                                                rotulo="Remover escala"
                                                destrutivo
                                                @selecionar="excluir(escala)"
                                            />
                                        </MenuDeAcoes>
                                    </div>
                                </div>

                                <p class="text-[13px] font-medium">
                                    {{
                                        escala.departamento_nome ??
                                        escala.membro_responsavel_nome ??
                                        'Sem responsável'
                                    }}
                                </p>
                                <p
                                    v-if="escala.equipe.length > 0"
                                    class="mt-1 text-[12px] text-muted-foreground"
                                >
                                    {{
                                        escala.equipe
                                            .map((i) => i.nome)
                                            .join(' · ')
                                    }}
                                </p>
                                <p
                                    v-if="escala.cardapio"
                                    class="mt-1.5 text-[12px] text-muted-foreground italic"
                                >
                                    {{ escala.cardapio }}
                                </p>
                            </div>
                        </template>

                        <button
                            v-else
                            type="button"
                            :disabled="!pode('cozinha.cadastrar')"
                            class="flex w-full items-center justify-between gap-3 text-left disabled:cursor-not-allowed disabled:opacity-60"
                            @click="abrirNova(dia, turno.value)"
                        >
                            <span class="text-[13px] text-muted-foreground">
                                {{ turno.label }} — sem escala
                            </span>
                            <span
                                v-if="pode('cozinha.cadastrar')"
                                class="inline-flex items-center gap-1 text-[12px] font-medium text-primary"
                            >
                                <Plus class="size-3.5" />
                                Escalar
                            </span>
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <!-- Modal da escala -->
    <Modal
        :open="modalAberto"
        :title="tituloModal"
        :eyebrow="form.data_escala ? formatarData(form.data_escala) : 'Cozinha'"
        max-width="2xl"
        @close="modalAberto = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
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
                    <label class="field-label" for="escala-data">Data</label>
                    <input
                        id="escala-data"
                        v-model="form.data_escala"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.data_escala" />
                </div>
                <CampoSelect
                    v-model="form.turno"
                    label="Turno"
                    :opcoes="opcoes.turnos"
                    :rotulo-vazio="null"
                    :error="form.errors.turno"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <CampoSelect
                    v-model="form.departamento_id"
                    label="Departamento responsável"
                    :opcoes="departamentos"
                    rotulo-vazio="Sem departamento"
                    :error="form.errors.departamento_id"
                />
                <CampoSelect
                    v-model="form.membro_responsavel_id"
                    label="Membro responsável"
                    :opcoes="membros"
                    rotulo-vazio="Sem membro"
                    :error="form.errors.membro_responsavel_id"
                />
                <CampoSelect
                    v-model="form.status"
                    label="Situação"
                    :opcoes="opcoes.status"
                    :rotulo-vazio="null"
                    :error="form.errors.status"
                />
            </div>

            <!-- Equipe -->
            <div>
                <div class="mb-2 flex items-center justify-between gap-3">
                    <span class="field-label">Equipe que serve</span>
                    <button
                        v-if="form.departamento_id"
                        type="button"
                        :disabled="carregandoSugestao"
                        class="rounded-lg border border-border px-3 py-1.5 text-[12px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground disabled:opacity-60"
                        @click="sugerirEquipe"
                    >
                        {{
                            carregandoSugestao
                                ? 'Buscando...'
                                : 'Puxar equipe do departamento'
                        }}
                    </button>
                </div>

                <div class="mb-2 flex items-center gap-2">
                    <div class="flex-1">
                        <SearchableSelect
                            v-model="membroParaAdicionar"
                            :options="[...membros]"
                            placeholder="Adicionar membro à equipe..."
                        />
                    </div>
                    <button
                        type="button"
                        class="grid size-[38px] shrink-0 place-items-center rounded-[10px] border border-border text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                        @click="adicionarMembro"
                    >
                        <Plus class="size-4" />
                    </button>
                </div>

                <p
                    v-if="form.equipe.length === 0"
                    class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
                >
                    Nenhum membro escalado ainda.
                </p>

                <ul
                    v-else
                    class="flex max-h-[28vh] flex-col gap-2 overflow-y-auto"
                >
                    <li
                        v-for="(integrante, indice) in form.equipe"
                        :key="integrante.membro_id"
                        class="flex items-center gap-2"
                    >
                        <span class="min-w-0 flex-1 truncate text-[13px]">
                            {{ nomeDoMembro(integrante.membro_id) }}
                        </span>
                        <input
                            v-model="integrante.funcao"
                            type="text"
                            placeholder="Função (cozinha, servir, limpeza)"
                            class="field-input max-w-[220px]"
                        />
                        <button
                            type="button"
                            class="grid size-[38px] shrink-0 place-items-center rounded-[10px] border border-border text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                            @click="removerMembro(indice)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </li>
                </ul>
                <InputError :message="form.errors.equipe" />
            </div>

            <CampoArea
                v-model="form.cardapio"
                label="Cardápio"
                placeholder="Arroz, feijão tropeiro, salada e suco."
                :error="form.errors.cardapio"
            />
            <CampoArea
                v-model="form.observacoes"
                label="Observações"
                :error="form.errors.observacoes"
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
                {{ form.processing ? 'Salvando...' : 'Salvar escala' }}
            </button>
        </template>
    </Modal>
</template>
