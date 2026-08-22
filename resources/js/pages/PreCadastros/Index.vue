<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    Search,
    XCircle,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import {
    SearchableSelect,
    SimpleSelect,
} from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { useSwal } from '@/composables/useSwal';
import { formatarCpf, formatarTelefone } from '@/lib/mascaras';
import * as preCadastros from '@/routes/pre-cadastros';

type Proposta = {
    id: number;
    nome: string;
    cpf: string | null;
    celular: string | null;
    email: string | null;
    idade: number | null;
    congregacao_nome: string | null;
    origem_rotulo: string;
    origem_tom: string;
    status: string;
    status_rotulo: string;
    status_tom: string;
    eh_atualizacao: boolean;
    membro_nome: string | null;
    criado_em: string | null;
};

const props = defineProps<{
    propostas: {
        data: Proposta[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        busca: string;
        origem: string;
        status: string;
        congregacao_id: string;
    };
    congregacoes: Array<{ value: string; label: string }>;
    opcoes: {
        status: Array<{ value: string; label: string }>;
        origens: Array<{ value: string; label: string }>;
    };
    estatisticas: {
        pendentes: number;
        em_quarentena: number;
        aprovados: number;
        recusados: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pré-cadastros', href: '/pre-cadastros' }],
    },
});

const { confirmAction, toastError } = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    preCadastros.index.url(),
    { ...props.filtros },
    { only: ['propostas', 'filtros', 'estatisticas'] },
);

const selecionados = ref<number[]>([]);

/**
 * Só proposta pendente pode ser aprovada em lote — as já resolvidas aparecem
 * na lista quando o filtro de status muda, e marcar uma delas não faria nada.
 */
const selecionaveis = computed(() =>
    props.propostas.data
        .filter((p) => p.status === 'pendente')
        .map((p) => p.id),
);

const todasMarcadas = computed(
    () =>
        selecionaveis.value.length > 0 &&
        selecionados.value.length === selecionaveis.value.length,
);

function alternarTodas(marcado: boolean): void {
    selecionados.value = marcado ? [...selecionaveis.value] : [];
}

function alternar(id: number, marcado: boolean): void {
    selecionados.value = marcado
        ? [...selecionados.value, id]
        : selecionados.value.filter((atual) => atual !== id);
}

// A troca de página traz outras linhas: manter a seleção antiga aprovaria
// fichas que ninguém está mais vendo.
watch(
    () => props.propostas.data,
    () => {
        selecionados.value = [];
    },
);

function abrirProposta(id: number): void {
    router.visit(preCadastros.show.url(id));
}

const loteForm = useForm<{ ids: number[] }>({ ids: [] });

type ConflitoDoLote = { id: number; nome: string; motivo: string };

// `PreCadastroController::lote()` reporta os conflitos em `flash.conflitos`
// (`{id, nome, motivo}` por proposta que ficou na fila) — sem isto a
// secretaria via so a contagem no toast, e as 740 fichas da importacao
// tornam esbarrar em CPF duplicado algo rotineiro, nao excepcional.
const conflitosDoLote = ref<ConflitoDoLote[]>([]);
const mensagensDeConflito = computed(() =>
    conflitosDoLote.value.map(
        (conflito) => `${conflito.nome} — ${conflito.motivo}`,
    ),
);

let pararDeOuvirFlash: (() => void) | undefined;

onMounted(() => {
    pararDeOuvirFlash = router.on('flash', (evento) => {
        const flash = (evento as CustomEvent).detail?.flash;
        const conflitos = flash?.conflitos as ConflitoDoLote[] | undefined;

        // Um flash sem `conflitos` (aprovacao 100% limpa) tem que limpar a
        // lista antiga — senao um lote seguinte, sem nenhum conflito,
        // deixaria o aviso do lote anterior preso na tela.
        conflitosDoLote.value = conflitos ?? [];
    });
});

onUnmounted(() => pararDeOuvirFlash?.());

async function aprovarSelecionadas(): Promise<void> {
    const quantas = selecionados.value.length;

    const confirmado = await confirmAction(
        `Aprovar ${quantas} ficha(s)?`,
        'Cada uma vira um membro ativo. Fichas com CPF já cadastrado ficam na fila.',
        'Aprovar',
    );

    if (!confirmado) {
        return;
    }

    conflitosDoLote.value = [];
    loteForm.ids = [...selecionados.value];
    loteForm.post(preCadastros.lote.url(), {
        preserveScroll: true,
        onSuccess: () => {
            selecionados.value = [];
        },
        onError: (erros) =>
            toastError(Object.values(erros)[0] ?? 'Não foi possível aprovar.'),
    });
}
</script>

<template>
    <Head title="Pré-cadastros" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            eyebrow="Secretaria"
            title="Pré-cadastros"
            description="Fichas aguardando aprovação — vindas da importação do sistema antigo e do link público."
        />

        <!--
            Finding 2 da revisao final: o toast de `aprovarSelecionadas()` so
            diz "N ficha(s) aprovada(s)" + a contagem de quantas ficaram na
            fila — a regra da spec e que os conflitos sejam "reportados,
            nunca silenciados", e uma contagem sozinha nao e o relatorio que
            o backend ja monta em `flash.conflitos`.
        -->
        <AlertError
            v-if="mensagensDeConflito.length > 0"
            title="Ficaram na fila sem aprovar"
            :errors="mensagensDeConflito"
        />

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Pendentes"
                :value="String(estatisticas.pendentes)"
                :icon="Clock"
                tone="warning"
            />
            <!--
                Sem este card, uma proposta em quarentena (colisão de CPF não
                confirmada no link público) fica invisível por padrão: o
                filtro de status abre em "Pendente" e nada mais avisa que
                ela existe. Tom e cor batem com StatusPreCadastro::Quarentena
                (tom "purple").
            -->
            <StatCard
                label="Em quarentena"
                :value="String(estatisticas.em_quarentena)"
                :icon="AlertTriangle"
                tone="purple"
            />
            <StatCard
                label="Aprovados"
                :value="String(estatisticas.aprovados)"
                :icon="CheckCircle2"
                tone="success"
            />
            <StatCard
                label="Recusados"
                :value="String(estatisticas.recusados)"
                :icon="XCircle"
                tone="danger"
            />
        </div>

        <section class="adm-card overflow-hidden">
            <div
                class="flex flex-col gap-3 border-b border-[color:var(--border-soft)] p-4 xl:flex-row xl:items-center"
            >
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por nome, CPF, celular ou e-mail"
                        class="field-input pl-9"
                    />
                </div>

                <div class="xl:w-44">
                    <SimpleSelect
                        v-model="filtros.status"
                        :options="opcoes.status"
                        allow-empty
                        empty-label="Todos os status"
                    />
                </div>

                <div class="xl:w-44">
                    <SimpleSelect
                        v-model="filtros.origem"
                        :options="opcoes.origens"
                        allow-empty
                        empty-label="Todas as origens"
                    />
                </div>

                <div class="xl:w-56">
                    <SearchableSelect
                        v-model="filtros.congregacao_id"
                        :options="congregacoes"
                        allow-empty
                        empty-label="Todas as congregações"
                    />
                </div>

                <button
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="limpar"
                >
                    Limpar
                </button>
            </div>

            <div
                v-if="selecionados.length > 0"
                class="flex flex-wrap items-center justify-between gap-3 border-b border-[color:var(--border-soft)] px-4 py-3"
            >
                <span class="text-sm"
                    >{{ selecionados.length }} ficha(s) selecionada(s)</span
                >
                <button
                    type="button"
                    class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    :disabled="loteForm.processing"
                    @click="aprovarSelecionadas"
                >
                    Aprovar selecionadas
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th class="w-10">
                                <CheckboxField
                                    :model-value="todasMarcadas"
                                    label="Selecionar todas as fichas pendentes desta página"
                                    hide-label
                                    @update:model-value="alternarTodas"
                                />
                            </th>
                            <th>Nome</th>
                            <th>CPF</th>
                            <th>Contato</th>
                            <th>Congregação</th>
                            <th>Origem</th>
                            <th>Situação</th>
                            <th>Recebida</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="proposta in propostas.data"
                            :key="proposta.id"
                            class="cursor-pointer"
                            @click="abrirProposta(proposta.id)"
                        >
                            <td @click.stop>
                                <CheckboxField
                                    :model-value="
                                        selecionados.includes(proposta.id)
                                    "
                                    :disabled="proposta.status !== 'pendente'"
                                    :label="`Selecionar a ficha de ${proposta.nome}`"
                                    hide-label
                                    @update:model-value="
                                        (marcado: boolean) =>
                                            alternar(proposta.id, marcado)
                                    "
                                />
                            </td>
                            <td>
                                <div class="font-medium">
                                    {{ proposta.nome }}
                                </div>
                                <div
                                    v-if="proposta.eh_atualizacao"
                                    class="text-xs text-muted-foreground"
                                >
                                    Atualização da ficha de
                                    {{ proposta.membro_nome }}
                                </div>
                                <div
                                    v-else-if="proposta.idade"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ proposta.idade }} anos
                                </div>
                            </td>
                            <td>{{ formatarCpf(proposta.cpf) }}</td>
                            <td>
                                <div>
                                    {{ formatarTelefone(proposta.celular) }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ proposta.email }}
                                </div>
                            </td>
                            <td class="text-muted-foreground">
                                {{ proposta.congregacao_nome ?? '—' }}
                            </td>
                            <td>
                                <StatusTag :tone="proposta.origem_tom">{{
                                    proposta.origem_rotulo
                                }}</StatusTag>
                            </td>
                            <td>
                                <StatusTag :tone="proposta.status_tom">{{
                                    proposta.status_rotulo
                                }}</StatusTag>
                            </td>
                            <td class="text-muted-foreground">
                                {{ proposta.criado_em }}
                            </td>
                        </tr>

                        <tr v-if="propostas.data.length === 0">
                            <td
                                colspan="8"
                                class="py-10 text-center text-muted-foreground"
                            >
                                Nenhuma ficha nesta situação. Quando alguém se
                                cadastrar pelo link público, ela aparece aqui.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Paginacao
                :links="propostas.links"
                :de="propostas.from"
                :ate="propostas.to"
                :total="propostas.total"
            />

            <div
                v-if="carregando"
                class="border-t border-[color:var(--border-soft)] px-4 py-2 text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
            >
                Carregando...
            </div>
        </section>
    </div>
</template>
