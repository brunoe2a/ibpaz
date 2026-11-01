<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    LayoutGrid,
    Paperclip,
    Pencil,
    Plus,
    Search,
    Trash2,
    Wrench,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { hojeIso } from '@/lib/datas';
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
import CheckboxField from '@/components/CheckboxField.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import { opcoesPorNome } from '@/lib/opcoes';
import * as manutencaoRoutes from '@/routes/manutencao';
import * as setoresRoutes from '@/routes/manutencao/setores';

type Chamado = {
    id: number;
    titulo: string;
    setor_nome: string | null;
    congregacao_nome: string | null;
    responsavel_nome: string | null;
    prioridade: string;
    prioridade_rotulo: string;
    prioridade_tom: string;
    status: string;
    status_rotulo: string;
    status_tom: string;
    data_abertura: string;
    data_prevista: string | null;
    data_conclusao: string | null;
    custo: string | null;
    anexos_count: number;
};

type Setor = {
    id: number;
    nome: string;
    ativo: boolean;
    congregacao_id: number;
    chamados_count: number;
};

const props = defineProps<{
    chamados: {
        data: Chamado[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        busca: string;
        congregacao_id: string;
        setor_id: string;
        status: string;
        prioridade: string;
        de: string;
        ate: string;
    };
    setores: Setor[];
    bens: { value: string; label: string; setor_id: number | null }[];
    congregacoes: OpcaoCongregacao[];
    responsaveis: { value: string; label: string }[];
    opcoes: {
        prioridades: { value: string; label: string }[];
        status: { value: string; label: string }[];
    };
    estatisticas: {
        abertos: number;
        em_andamento: number;
        concluidos_no_mes: number;
        urgentes: number;
    };
    relatorio_por_setor: {
        setor_id: number;
        setor_nome: string;
        total: number;
        custo_total: number;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Manutenção', href: '/manutencao' }],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    manutencaoRoutes.index.url(),
    { ...props.filtros },
    { only: ['chamados', 'filtros', 'estatisticas', 'relatorio_por_setor'] },
);

function definirCongregacao(valor: number | null): void {
    filtros.congregacao_id = valor === null ? '' : String(valor);
}

const setoresParaSelect = computed(() =>
    props.setores.map((s) => ({ value: String(s.id), label: s.nome })),
);

const custoTotal = computed(() =>
    props.relatorio_por_setor.reduce((total, l) => total + l.custo_total, 0),
);

function moeda(valor: number | string | null): string {
    if (valor === null) {
        return '—';
    }

    return Number(valor).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });
}

// ------------------------------------------------------------ Novo chamado
const modalChamado = ref(false);

const formChamado = useForm({
    congregacao_id: null as number | null,
    setor_id: null as string | null,
    bem_id: null as string | null,
    bem_em_manutencao: false,
    titulo: '',
    descricao: null as string | null,
    prioridade: 'media',
    responsavel_id: null as string | null,
    data_abertura: hojeIso(),
    data_prevista: null as string | null,
    fotos: [] as File[],
});

function abrirNovoChamado(): void {
    formChamado.reset();
    formChamado.clearErrors();
    formChamado.prioridade = 'media';
    formChamado.data_abertura = hojeIso();
    modalChamado.value = true;
}

function selecionarFotos(evento: Event): void {
    formChamado.fotos = Array.from(
        (evento.target as HTMLInputElement).files ?? [],
    );
}

const bensDoSetor = computed(() =>
    props.bens.filter((bem) => String(bem.setor_id) === formChamado.setor_id),
);

function salvarChamado(): void {
    formChamado.post(manutencaoRoutes.store.url(), {
        forceFormData: true,
        onSuccess: () => {
            modalChamado.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

// ---------------------------------------------------------------- Setores
const modalSetores = ref(false);

const formSetor = useForm({
    congregacao_id: null as number | null,
    nome: '',
});

function salvarSetor(): void {
    formSetor.post(setoresRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            formSetor.reset();
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

const setorEmEdicao = ref<Setor | null>(null);
const formEdicaoSetor = useForm({ nome: '', ativo: true });

function editarSetor(setor: Setor): void {
    formEdicaoSetor.clearErrors();
    formEdicaoSetor.nome = setor.nome;
    formEdicaoSetor.ativo = setor.ativo;
    setorEmEdicao.value = setor;
}

function salvarEdicaoSetor(): void {
    if (setorEmEdicao.value === null) {
        return;
    }

    formEdicaoSetor.put(setoresRoutes.update.url(setorEmEdicao.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            setorEmEdicao.value = null;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

function removerSetor(setor: Setor): void {
    void confirmDelete(
        setor.chamados_count > 0
            ? `${setor.nome} tem chamados registrados e será inativado, não excluído.`
            : `O setor ${setor.nome} será removido.`,
        setoresRoutes.destroy.url(setor.id),
        { preserveState: true },
    );
}

const opcoesDeSetor = computed(() => opcoesPorNome(props.setores));
</script>

<template>
    <Head title="Manutenção" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Manutenção do "
            title-accent="patrimônio"
            description="Chamados por setor, com prioridade, linha do tempo e fotos do antes e do depois."
        >
            <template #actions>
                <button
                    v-if="pode('manutencao.visualizar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="modalSetores = true"
                >
                    <LayoutGrid class="size-4" />
                    Setores
                </button>
                <button
                    v-if="pode('manutencao.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirNovoChamado"
                >
                    <Plus class="size-4" />
                    Abrir chamado
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Abertos"
                :value="String(estatisticas.abertos)"
                :icon="Wrench"
                tone="warning"
            />
            <StatCard
                label="Em andamento"
                :value="String(estatisticas.em_andamento)"
                :icon="Clock"
                tone="info"
            />
            <StatCard
                label="Concluídos no mês"
                :value="String(estatisticas.concluidos_no_mes)"
                :icon="CheckCircle2"
                tone="success"
            />
            <StatCard
                label="Urgentes na fila"
                :value="String(estatisticas.urgentes)"
                :icon="AlertTriangle"
                :tone="estatisticas.urgentes > 0 ? 'danger' : 'success'"
                :footer="
                    estatisticas.urgentes > 0
                        ? 'Precisam de atenção agora'
                        : 'Nenhuma urgência em aberto'
                "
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
                    placeholder="Buscar por título ou descrição..."
                    class="field-input pl-9"
                />
            </div>

            <div class="xl:w-48">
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

            <div class="xl:w-52">
                <SimpleSelect
                    v-model="filtros.setor_id"
                    :options="opcoesDeSetor"
                    allow-empty
                    empty-label="Todos os setores"
                    placeholder="Todos os setores"
                />
            </div>

            <div class="xl:w-40">
                <SimpleSelect
                    v-model="filtros.status"
                    :options="[...opcoes.status]"
                    allow-empty
                    empty-label="Todos os status"
                    placeholder="Todos os status"
                />
            </div>

            <div class="xl:w-40">
                <SimpleSelect
                    v-model="filtros.prioridade"
                    :options="[...opcoes.prioridades]"
                    allow-empty
                    empty-label="Prioridades"
                    placeholder="Prioridades"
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

        <div class="grid gap-5 xl:grid-cols-[1fr_320px]">
            <!-- Chamados -->
            <section class="adm-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Chamado</th>
                                <th>Setor</th>
                                <th>Prioridade</th>
                                <th>Status</th>
                                <th>Abertura</th>
                                <th>Custo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="chamado in chamados.data"
                                :key="chamado.id"
                            >
                                <td>
                                    <Link
                                        :href="
                                            manutencaoRoutes.show.url(
                                                chamado.id,
                                            )
                                        "
                                        class="flex flex-col"
                                    >
                                        <span
                                            class="font-medium hover:text-primary"
                                        >
                                            {{ chamado.titulo }}
                                        </span>
                                        <span
                                            v-if="chamado.responsavel_nome"
                                            class="text-[12px] text-muted-foreground"
                                        >
                                            {{ chamado.responsavel_nome }}
                                        </span>
                                    </Link>
                                </td>
                                <td class="text-muted-foreground">
                                    {{ chamado.setor_nome ?? '—' }}
                                </td>
                                <td>
                                    <StatusTag :tone="chamado.prioridade_tom">
                                        {{ chamado.prioridade_rotulo }}
                                    </StatusTag>
                                </td>
                                <td>
                                    <StatusTag :tone="chamado.status_tom">
                                        {{ chamado.status_rotulo }}
                                    </StatusTag>
                                </td>
                                <td class="text-muted-foreground">
                                    <div class="flex items-center gap-2">
                                        {{
                                            formatarData(chamado.data_abertura)
                                        }}
                                        <span
                                            v-if="chamado.anexos_count > 0"
                                            class="inline-flex items-center gap-0.5 text-[11px]"
                                        >
                                            <Paperclip class="size-3" />
                                            {{ chamado.anexos_count }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-muted-foreground">
                                    {{ moeda(chamado.custo) }}
                                </td>
                            </tr>

                            <tr v-if="chamados.data.length === 0">
                                <td colspan="6" class="py-14 text-center">
                                    <Wrench
                                        class="mx-auto mb-3 size-8 text-muted-foreground/40"
                                    />
                                    <p class="font-medium">
                                        Nenhum chamado encontrado
                                    </p>
                                    <p
                                        class="mt-1 text-[13px] text-muted-foreground"
                                    >
                                        Ajuste a busca ou os filtros para ver
                                        outros resultados.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Paginacao
                    :links="chamados.links"
                    :de="chamados.from"
                    :ate="chamados.to"
                    :total="chamados.total"
                />

                <div
                    v-if="carregando"
                    class="border-t border-[color:var(--border-soft)] px-4 py-2 text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                >
                    Carregando...
                </div>
            </section>

            <!-- Relatório por setor -->
            <aside class="adm-card h-fit p-5">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="adm-title text-sm">Por setor</h2>
                    <a
                        :href="
                            manutencaoRoutes.exportar.url({
                                query: { ...filtros },
                            })
                        "
                        class="text-[12px] font-medium text-primary"
                    >
                        Exportar
                    </a>
                </div>

                <p
                    v-if="relatorio_por_setor.length === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Nenhum chamado no filtro atual.
                </p>

                <ul v-else class="flex flex-col">
                    <li
                        v-for="linha in relatorio_por_setor"
                        :key="linha.setor_id"
                        class="flex items-center justify-between gap-3 border-b border-[color:var(--border-soft)] py-2 last:border-0"
                    >
                        <span class="min-w-0 truncate text-[13px]">
                            {{ linha.setor_nome }}
                        </span>
                        <span class="flex shrink-0 items-center gap-3">
                            <span
                                class="font-mono text-[11px] text-muted-foreground"
                            >
                                {{ linha.total }}
                            </span>
                            <span class="text-[12.5px] font-medium">
                                {{ moeda(linha.custo_total) }}
                            </span>
                        </span>
                    </li>
                </ul>

                <div
                    v-if="relatorio_por_setor.length > 0"
                    class="mt-3 flex items-center justify-between gap-3 border-t border-dashed border-[color:var(--border-soft)] pt-3"
                >
                    <span class="field-label">Custo total</span>
                    <span class="font-display text-base font-bold">
                        {{ moeda(custoTotal) }}
                    </span>
                </div>
            </aside>
        </div>
    </div>

    <!-- Modal: novo chamado -->
    <Modal
        :open="modalChamado"
        title="Abrir chamado de manutenção"
        eyebrow="Patrimônio"
        max-width="2xl"
        @close="modalChamado = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarChamado">
            <CampoTexto
                v-model="formChamado.titulo"
                label="Título"
                placeholder="Vazamento no banheiro masculino"
                :error="formChamado.errors.titulo"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label">Congregação</label>
                    <CongregacaoSelect
                        v-model="formChamado.congregacao_id"
                        :congregacoes="congregacoes"
                        class="mt-1"
                    />
                    <InputError :message="formChamado.errors.congregacao_id" />
                </div>
                <CampoSelect
                    v-model="formChamado.setor_id"
                    label="Setor"
                    :opcoes="setoresParaSelect"
                    rotulo-vazio="Selecione o setor"
                    :error="formChamado.errors.setor_id"
                />
            </div>

            <template v-if="bensDoSetor.length > 0">
                <CampoSelect
                    v-model="formChamado.bem_id"
                    label="Bem"
                    :opcoes="bensDoSetor"
                    rotulo-vazio="Nenhum bem específico"
                    :error="formChamado.errors.bem_id"
                />
                <CheckboxField
                    v-if="formChamado.bem_id"
                    v-model="formChamado.bem_em_manutencao"
                    label="Tirar o bem de uso"
                    description="Só marque se o bem parou. Um ruído não tira o aparelho de uso."
                />
            </template>

            <CampoArea
                v-model="formChamado.descricao"
                label="Descrição"
                :error="formChamado.errors.descricao"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoSelect
                    v-model="formChamado.prioridade"
                    label="Prioridade"
                    :opcoes="opcoes.prioridades"
                    :rotulo-vazio="null"
                    :error="formChamado.errors.prioridade"
                />
                <CampoSelect
                    v-model="formChamado.responsavel_id"
                    label="Responsável (opcional)"
                    :opcoes="responsaveis"
                    rotulo-vazio="Sem responsável"
                    :error="formChamado.errors.responsavel_id"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoData
                    v-model="formChamado.data_abertura"
                    label="Data de abertura"
                    :error="formChamado.errors.data_abertura"
                />
                <CampoData
                    v-model="formChamado.data_prevista"
                    label="Previsão (opcional)"
                    :error="formChamado.errors.data_prevista"
                />
            </div>

            <div>
                <label class="field-label">Fotos do problema (até 6)</label>
                <input
                    type="file"
                    accept="image/*"
                    multiple
                    class="mt-1 block w-full text-[12px] text-muted-foreground file:mr-2 file:rounded-md file:border-0 file:bg-secondary file:px-2.5 file:py-1.5 file:text-[12px] file:font-medium file:text-foreground"
                    @change="selecionarFotos"
                />
                <InputError :message="formChamado.errors.fotos" />
            </div>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalChamado = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formChamado.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarChamado"
            >
                {{ formChamado.processing ? 'Abrindo...' : 'Abrir chamado' }}
            </button>
        </template>
    </Modal>

    <!-- Modal: setores -->
    <Modal
        :open="modalSetores"
        title="Setores da igreja"
        eyebrow="Onde a manutenção acontece"
        max-width="lg"
        @close="modalSetores = false"
    >
        <div
            v-if="setorEmEdicao"
            class="mb-4 flex flex-col gap-3 rounded-[10px] border border-dashed border-border p-4"
        >
            <CampoTexto
                v-model="formEdicaoSetor.nome"
                label="Editar setor"
                :error="formEdicaoSetor.errors.nome"
            />
            <CheckboxField
                v-model="formEdicaoSetor.ativo"
                label="Setor ativo"
                description="Inativo, ele deixa de aparecer para novos chamados."
            />
            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2 text-[13px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="setorEmEdicao = null"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    :disabled="formEdicaoSetor.processing"
                    class="rounded-[10px] bg-primary px-4 py-2 text-[13px] font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    @click="salvarEdicaoSetor"
                >
                    Salvar alterações
                </button>
            </div>
        </div>
        <div
            v-else-if="pode('manutencao.cadastrar')"
            class="mb-4 flex flex-col gap-3 rounded-[10px] border border-dashed border-border p-4"
        >
            <CampoTexto
                v-model="formSetor.nome"
                label="Novo setor"
                placeholder="Templo Principal"
                :error="formSetor.errors.nome"
            />
            <div>
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="formSetor.congregacao_id"
                    :congregacoes="congregacoes"
                    class="mt-1"
                />
                <InputError :message="formSetor.errors.congregacao_id" />
            </div>
            <button
                type="button"
                :disabled="formSetor.processing"
                class="self-end rounded-[10px] bg-primary px-4 py-2 text-[13px] font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarSetor"
            >
                Adicionar setor
            </button>
        </div>

        <ul class="flex max-h-[45vh] flex-col gap-1 overflow-y-auto">
            <li
                v-for="setor in setores"
                :key="setor.id"
                class="flex items-center justify-between gap-3 rounded-[10px] px-3 py-2.5 transition-colors hover:bg-secondary"
            >
                <div class="flex min-w-0 flex-col">
                    <span class="truncate text-[13px] font-medium">
                        {{ setor.nome }}
                    </span>
                    <span class="text-[11.5px] text-muted-foreground">
                        {{ setor.chamados_count }} chamado(s)
                    </span>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <StatusTag :tone="setor.ativo ? 'success' : 'neutral'">
                        {{ setor.ativo ? 'Ativo' : 'Inativo' }}
                    </StatusTag>
                    <MenuDeAcoes
                        v-if="
                            pode('manutencao.editar') ||
                            pode('manutencao.deletar')
                        "
                    >
                        <ItemDeAcao
                            v-if="pode('manutencao.editar')"
                            :icone="Pencil"
                            rotulo="Editar setor"
                            @selecionar="editarSetor(setor)"
                        />
                        <ItemDeAcao
                            v-if="pode('manutencao.deletar')"
                            :icone="Trash2"
                            rotulo="Remover setor"
                            destrutivo
                            @selecionar="removerSetor(setor)"
                        />
                    </MenuDeAcoes>
                </div>
            </li>

            <li
                v-if="setores.length === 0"
                class="px-3 py-6 text-center text-[13px] text-muted-foreground"
            >
                Nenhum setor cadastrado.
            </li>
        </ul>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalSetores = false"
            >
                Fechar
            </button>
        </template>
    </Modal>
</template>
