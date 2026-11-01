<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Camera,
    History,
    ListChecks,
    Pencil,
    Receipt,
    Repeat,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { hojeIso } from '@/lib/datas';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import InputError from '@/components/InputError.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as contasPagarRoutes from '@/routes/financeiro/contas-pagar';
import * as manutencaoRoutes from '@/routes/manutencao';
import * as anexosRoutes from '@/routes/manutencao/anexos';
import * as tarefasRoutes from '@/routes/tarefas';

type Anexo = {
    id: number;
    url: string | null;
    momento: string;
    nome_original: string | null;
};

type Movimento = {
    id: number;
    status_anterior: string | null;
    status_novo: string;
    status_tom: string;
    observacao: string | null;
    registrado_por: string | null;
    quando: string | null;
};

const props = defineProps<{
    chamado: {
        id: number;
        titulo: string;
        descricao: string | null;
        setor_id: number;
        congregacao_id: number;
        responsavel_id: number | null;
        prioridade: string;
        setor_nome: string | null;
        congregacao_nome: string | null;
        aberto_por: string | null;
        responsavel_nome: string | null;
        prioridade_rotulo: string;
        prioridade_tom: string;
        status: string;
        status_rotulo: string;
        status_tom: string;
        data_abertura: string;
        data_prevista: string | null;
        data_conclusao: string | null;
        custo: string | null;
        pode_gerar_conta: boolean;
        observacoes_conclusao: string | null;
        proximos_status: { value: string; label: string }[];
    };
    anexos: Anexo[];
    movimentos: Movimento[];
    responsaveis: { value: string; label: string }[];
    opcoes: { prioridades: { value: string; label: string }[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Manutenção', href: '/manutencao' },
            { title: 'Chamado', href: '/manutencao' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const fotosAntes = computed(() =>
    props.anexos.filter((a) => a.momento === 'antes'),
);
const fotosDepois = computed(() =>
    props.anexos.filter((a) => a.momento === 'depois'),
);

function moeda(valor: string | null): string {
    if (valor === null) {
        return '—';
    }

    return Number(valor).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });
}

// ------------------------------------------------------------ Mover status
const modalMover = ref(false);

const formMover = useForm({
    status: '',
    data_conclusao: hojeIso(),
    observacao: '',
    custo: '' as string | number,
});

function gerarConta(): void {
    router.post(contasPagarRoutes.doChamado.url(props.chamado.id));
}

const vaiConcluir = computed(() => formMover.status === 'concluido');
const vaiCancelar = computed(() => formMover.status === 'cancelado');

function abrirMover(): void {
    formMover.clearErrors();
    formMover.status = props.chamado.proximos_status[0]?.value ?? '';
    formMover.data_conclusao = hojeIso();
    formMover.observacao = '';
    formMover.custo = props.chamado.custo ?? '';
    modalMover.value = true;
}

function salvarMover(): void {
    formMover.post(manutencaoRoutes.mover.url(props.chamado.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalMover.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

// -------------------------------------------------------------- Edição
const modalEdicao = ref(false);

// Congregação e setor ficam como estão: o bem do chamado pertence ao setor.
const formEdicao = useForm({
    congregacao_id: 0,
    setor_id: 0,
    titulo: '',
    descricao: null as string | null,
    prioridade: '' as string | null,
    responsavel_id: null as string | null,
    data_abertura: '' as string | null,
    data_prevista: null as string | null,
});

function abrirEdicao(): void {
    const c = props.chamado;
    formEdicao.clearErrors();
    formEdicao.congregacao_id = c.congregacao_id;
    formEdicao.setor_id = c.setor_id;
    formEdicao.titulo = c.titulo;
    formEdicao.descricao = c.descricao;
    formEdicao.prioridade = c.prioridade;
    formEdicao.responsavel_id =
        c.responsavel_id !== null ? String(c.responsavel_id) : null;
    formEdicao.data_abertura = c.data_abertura;
    formEdicao.data_prevista = c.data_prevista;
    modalEdicao.value = true;
}

function salvarEdicao(): void {
    formEdicao.put(manutencaoRoutes.update.url(props.chamado.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalEdicao.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

// ---------------------------------------------------------------- Fotos
const modalFotos = ref(false);

const formFotos = useForm({
    fotos: [] as File[],
    momento: 'depois',
});

function selecionarFotos(evento: Event): void {
    formFotos.fotos = Array.from(
        (evento.target as HTMLInputElement).files ?? [],
    );
}

function enviarFotos(): void {
    formFotos.post(anexosRoutes.store.url(props.chamado.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            modalFotos.value = false;
            formFotos.reset();
        },
        onError: () => toastError('Confira os arquivos enviados.'),
    });
}

function removerAnexo(anexo: Anexo): void {
    void confirmDelete(
        'Esta foto será removida do chamado.',
        anexosRoutes.destroy.url({
            chamado: props.chamado.id,
            anexo: anexo.id,
        }),
        { preserveState: true },
    );
}

function excluirChamado(): void {
    void confirmDelete(
        `O chamado "${props.chamado.titulo}" será removido.`,
        manutencaoRoutes.destroy.url(props.chamado.id),
    );
}
</script>

<template>
    <Head :title="chamado.titulo" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="chamado.titulo"
            :description="`${chamado.setor_nome ?? 'Sem setor'} · ${chamado.congregacao_nome ?? 'IBPaz'}`"
            eyebrow="Chamado de manutenção"
        >
            <template #actions>
                <Link
                    :href="manutencaoRoutes.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
                <button
                    v-if="
                        chamado.pode_gerar_conta && pode('financeiro.cadastrar')
                    "
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                    @click="gerarConta"
                >
                    <Receipt class="size-4" />
                    Gerar conta a pagar
                </button>
                <Link
                    v-if="pode('tarefas.cadastrar')"
                    :href="
                        tarefasRoutes.index.url({
                            query: {
                                origem_tipo: 'chamado',
                                origem_id: chamado.id,
                            },
                        })
                    "
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                >
                    <ListChecks class="size-4" />
                    Criar tarefa
                </Link>
                <button
                    v-if="pode('manutencao.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="abrirEdicao"
                >
                    <Pencil class="size-4" />
                    Editar chamado
                </button>
                <button
                    v-if="pode('manutencao.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="modalFotos = true"
                >
                    <Camera class="size-4" />
                    Anexar fotos
                </button>
                <button
                    v-if="
                        pode('manutencao.editar') &&
                        chamado.proximos_status.length > 0
                    "
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirMover"
                >
                    <Repeat class="size-4" />
                    Mudar status
                </button>
            </template>
        </PageHero>

        <div class="grid gap-5 xl:grid-cols-[1fr_340px]">
            <div class="flex flex-col gap-5">
                <!-- Dados -->
                <section class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <StatusTag :tone="chamado.status_tom">
                            {{ chamado.status_rotulo }}
                        </StatusTag>
                        <StatusTag :tone="chamado.prioridade_tom">
                            Prioridade {{ chamado.prioridade_rotulo }}
                        </StatusTag>
                    </div>

                    <p
                        v-if="chamado.descricao"
                        class="mb-5 text-sm leading-relaxed whitespace-pre-line"
                    >
                        {{ chamado.descricao }}
                    </p>

                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="field-label">Aberto por</dt>
                            <dd class="text-sm">
                                {{ chamado.aberto_por ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Responsável</dt>
                            <dd class="text-sm">
                                {{ chamado.responsavel_nome ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Custo</dt>
                            <dd class="text-sm">{{ moeda(chamado.custo) }}</dd>
                        </div>
                        <div>
                            <dt class="field-label">Abertura</dt>
                            <dd class="text-sm">
                                {{ formatarData(chamado.data_abertura) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Previsão</dt>
                            <dd class="text-sm">
                                {{ formatarData(chamado.data_prevista) || '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Conclusão</dt>
                            <dd class="text-sm">
                                {{
                                    formatarData(chamado.data_conclusao) || '—'
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="chamado.observacoes_conclusao"
                            class="sm:col-span-3"
                        >
                            <dt class="field-label">
                                Observações da conclusão
                            </dt>
                            <dd class="text-sm whitespace-pre-line">
                                {{ chamado.observacoes_conclusao }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- Fotos -->
                <section v-if="anexos.length > 0" class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex items-center gap-2">
                        <Camera class="size-4 text-primary" />
                        <h2 class="adm-title text-sm">Fotos</h2>
                    </div>

                    <template
                        v-for="grupo in [
                            { titulo: 'Antes', itens: fotosAntes },
                            { titulo: 'Depois', itens: fotosDepois },
                        ]"
                        :key="grupo.titulo"
                    >
                        <div
                            v-if="grupo.itens.length > 0"
                            class="mb-4 last:mb-0"
                        >
                            <p class="field-label mb-2">{{ grupo.titulo }}</p>
                            <div class="flex flex-wrap gap-3">
                                <figure
                                    v-for="anexo in grupo.itens"
                                    :key="anexo.id"
                                    class="relative"
                                >
                                    <a
                                        :href="anexo.url ?? '#'"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <img
                                            :src="anexo.url ?? ''"
                                            :alt="anexo.nome_original ?? 'Foto'"
                                            class="size-28 rounded-[10px] border border-border object-cover"
                                        />
                                    </a>
                                    <!--
                                        Sempre visível: com a ação só no hover,
                                        quem usa toque ou teclado não a alcança.
                                    -->
                                    <div
                                        v-if="pode('manutencao.editar')"
                                        class="absolute top-1 right-1 rounded-lg bg-card/90 shadow-sm"
                                    >
                                        <MenuDeAcoes>
                                            <ItemDeAcao
                                                :icone="Trash2"
                                                rotulo="Remover foto"
                                                destrutivo
                                                @selecionar="
                                                    removerAnexo(anexo)
                                                "
                                            />
                                        </MenuDeAcoes>
                                    </div>
                                </figure>
                            </div>
                        </div>
                    </template>
                </section>
            </div>

            <!-- Linha do tempo -->
            <aside class="adm-card h-fit p-5">
                <div class="mb-4 flex items-center gap-2">
                    <History class="size-4 text-muted-foreground" />
                    <h2 class="adm-title text-sm">Linha do tempo</h2>
                </div>

                <ol class="flex flex-col gap-3">
                    <li
                        v-for="movimento in movimentos"
                        :key="movimento.id"
                        class="border-l-2 border-[color:var(--border-soft)] pl-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusTag :tone="movimento.status_tom">
                                {{ movimento.status_novo }}
                            </StatusTag>
                            <span
                                class="font-mono text-[10.5px] text-muted-foreground"
                            >
                                {{ movimento.quando }}
                            </span>
                        </div>
                        <p
                            v-if="movimento.status_anterior"
                            class="mt-1 text-[12px] text-muted-foreground"
                        >
                            Antes: {{ movimento.status_anterior }}
                        </p>
                        <p
                            v-if="movimento.observacao"
                            class="mt-1 text-[12.5px]"
                        >
                            {{ movimento.observacao }}
                        </p>
                        <p
                            v-if="movimento.registrado_por"
                            class="mt-0.5 text-[11.5px] text-muted-foreground"
                        >
                            por {{ movimento.registrado_por }}
                        </p>
                    </li>
                </ol>

                <button
                    v-if="pode('manutencao.deletar')"
                    type="button"
                    class="mt-5 inline-flex items-center gap-1.5 text-[12.5px] font-medium text-destructive"
                    @click="excluirChamado"
                >
                    <Trash2 class="size-3.5" />
                    Remover chamado
                </button>
            </aside>
        </div>
    </div>

    <!-- Modal: mudar status -->
    <Modal
        :open="modalMover"
        title="Mudar status do chamado"
        eyebrow="Fica na linha do tempo"
        max-width="lg"
        @close="modalMover = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarMover">
            <CampoSelect
                v-model="formMover.status"
                label="Novo status"
                :opcoes="chamado.proximos_status"
                :rotulo-vazio="null"
                :error="formMover.errors.status"
            />

            <CampoData
                v-if="vaiConcluir"
                v-model="formMover.data_conclusao"
                label="Data de conclusão"
                :error="formMover.errors.data_conclusao"
            />

            <CampoArea
                v-model="formMover.observacao"
                :label="vaiCancelar ? 'Motivo do cancelamento' : 'Observação'"
                :dica="
                    vaiCancelar
                        ? 'Obrigatório — fica registrado na linha do tempo.'
                        : undefined
                "
                :error="formMover.errors.observacao"
            />

            <div>
                <label class="field-label" for="chamado-custo">
                    Custo (opcional)
                </label>
                <input
                    id="chamado-custo"
                    v-model="formMover.custo"
                    type="number"
                    step="0.01"
                    min="0"
                    placeholder="0,00"
                    class="field-input mt-1"
                />
                <InputError :message="formMover.errors.custo" />
            </div>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalMover = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formMover.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarMover"
            >
                {{ formMover.processing ? 'Salvando...' : 'Registrar' }}
            </button>
        </template>
    </Modal>

    <!-- Modal: anexar fotos -->
    <Modal
        :open="modalFotos"
        title="Anexar fotos"
        eyebrow="Antes e depois"
        @close="modalFotos = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="enviarFotos">
            <CampoSelect
                v-model="formFotos.momento"
                label="Momento"
                :opcoes="[
                    { value: 'antes', label: 'Antes' },
                    { value: 'depois', label: 'Depois' },
                ]"
                :rotulo-vazio="null"
                :error="formFotos.errors.momento"
            />

            <div>
                <label class="field-label">Fotos (até 6)</label>
                <input
                    type="file"
                    accept="image/*"
                    multiple
                    class="mt-1 block w-full text-[12px] text-muted-foreground file:mr-2 file:rounded-md file:border-0 file:bg-secondary file:px-2.5 file:py-1.5 file:text-[12px] file:font-medium file:text-foreground"
                    @change="selecionarFotos"
                />
                <InputError :message="formFotos.errors.fotos" />
            </div>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalFotos = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formFotos.processing || formFotos.fotos.length === 0"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="enviarFotos"
            >
                {{ formFotos.processing ? 'Enviando...' : 'Enviar' }}
            </button>
        </template>
    </Modal>

    <!-- Modal: editar chamado -->
    <Modal
        :open="modalEdicao"
        title="Editar chamado"
        eyebrow="Manutenção"
        max-width="xl"
        @close="modalEdicao = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarEdicao">
            <CampoTexto
                v-model="formEdicao.titulo"
                label="Título"
                :error="formEdicao.errors.titulo"
            />
            <CampoArea
                v-model="formEdicao.descricao"
                label="Descrição"
                :error="formEdicao.errors.descricao"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoSelect
                    v-model="formEdicao.prioridade"
                    label="Prioridade"
                    :opcoes="opcoes.prioridades"
                    :rotulo-vazio="null"
                    :error="formEdicao.errors.prioridade"
                />
                <CampoSelect
                    v-model="formEdicao.responsavel_id"
                    label="Responsável"
                    :opcoes="responsaveis"
                    rotulo-vazio="Sem responsável"
                    :error="formEdicao.errors.responsavel_id"
                />
                <CampoData
                    v-model="formEdicao.data_abertura"
                    label="Data de abertura"
                    :error="formEdicao.errors.data_abertura"
                />
                <CampoData
                    v-model="formEdicao.data_prevista"
                    label="Previsão"
                    :error="formEdicao.errors.data_prevista"
                />
            </div>
            <InputError :message="formEdicao.errors.setor_id" />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalEdicao = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formEdicao.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarEdicao"
            >
                {{
                    formEdicao.processing ? 'Salvando...' : 'Salvar alterações'
                }}
            </button>
        </template>
    </Modal>
</template>
