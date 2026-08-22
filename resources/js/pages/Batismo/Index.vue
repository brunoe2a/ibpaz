<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Droplets,
    FileText,
    GraduationCap,
    Link2,
    Pencil,
    Plus,
    Search,
    Trash2,
    UserPlus,
    UsersRound,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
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
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarTelefone } from '@/lib/mascaras';
import { opcoesPorNome } from '@/lib/opcoes';
import * as batismoRoutes from '@/routes/batismo';
import * as turmasRoutes from '@/routes/turmas-batismo';

type Candidato = {
    id: number;
    nome: string;
    celular: string | null;
    turma_nome: string | null;
    congregacao_nome: string | null;
    status: string;
    status_rotulo: string;
    status_tom: string;
    deseja_ser_membro: boolean;
    membro_id: number | null;
    batismo_data: string | null;
};

type Turma = {
    id: number;
    nome: string;
    professor: string | null;
    data_inicio: string | null;
    data_fim: string | null;
    status: string;
    status_rotulo: string;
    status_tom: string;
    candidatos_count: number;
};

const props = defineProps<{
    candidatos: {
        data: Candidato[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    turmas: Turma[];
    filtros: {
        busca: string;
        congregacao_id: string;
        status: string;
        turma_batismo_id: string;
    };
    congregacoes: OpcaoCongregacao[];
    membros_sem_candidatura: { value: string; label: string }[];
    opcoes: {
        status: { value: string; label: string }[];
        status_turma: { value: string; label: string }[];
    };
    estatisticas: {
        ativos: number;
        batizados_no_ano: number;
        viraram_membros: number;
        membros_por_batismo: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Batismo', href: '/batismo' }],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    batismoRoutes.index.url(),
    { ...props.filtros },
    { only: ['candidatos', 'filtros', 'estatisticas'] },
);

function definirCongregacao(valor: number | null): void {
    filtros.congregacao_id = valor === null ? '' : String(valor);
}

// ------------------------------------------------------------ Nova turma
const modalTurma = ref(false);

// ------------------------- Inscrever quem já é membro
const modalMembro = ref(false);
const membroEscolhido = ref('');

/**
 * Leva para a ficha já preenchida com o cadastro do membro.
 *
 * O preenchimento é feito no servidor (`batismo.create?membro_id=`), e não
 * copiando campos no cliente: o recorte de congregação e a permissão precisam
 * valer também para este caminho.
 */
function inscreverMembro(): void {
    if (membroEscolhido.value === '') {
        return;
    }

    router.get(
        batismoRoutes.create.url({
            query: { membro_id: membroEscolhido.value },
        }),
    );
}

const formTurma = useForm({
    congregacao_id: null as number | null,
    nome: '',
    data_inicio: null as string | null,
    data_fim: null as string | null,
    professor: null as string | null,
    status: 'aberta',
    observacoes: null as string | null,
});

function abrirNovaTurma(): void {
    formTurma.reset();
    formTurma.clearErrors();
    formTurma.status = 'aberta';
    modalTurma.value = true;
}

function salvarTurma(): void {
    formTurma.post(turmasRoutes.store.url(), {
        onSuccess: () => {
            modalTurma.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

// -------------------------------------------------- Registrar batismo (1)
const modalBatismo = ref(false);
const candidatoSelecionado = ref<Candidato | null>(null);

const formBatismo = useForm({
    batismo_local: '',
    batismo_data: new Date().toISOString().slice(0, 10),
});

function abrirBatismo(candidato: Candidato): void {
    candidatoSelecionado.value = candidato;
    formBatismo.clearErrors();
    formBatismo.batismo_local = '';
    formBatismo.batismo_data = new Date().toISOString().slice(0, 10);
    modalBatismo.value = true;
}

function salvarBatismo(): void {
    if (!candidatoSelecionado.value) {
        return;
    }

    formBatismo.post(
        batismoRoutes.registrar.url(candidatoSelecionado.value.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                modalBatismo.value = false;
            },
            onError: () => toastError('Confira os campos destacados.'),
        },
    );
}

// `cpf` não é campo do formulário (o CPF vem pronto da ficha do candidato) —
// por isso não está no objeto passado a `useForm`, e `formBatismo.errors` não
// o tipa. O backend ainda pode devolvê-lo (ConflitoDeCpf, via `withErrors`),
// daí o cast controlado só para ler essa chave específica.
const erroCpfBatismo = computed(
    () => (formBatismo.errors as Record<string, string | undefined>).cpf,
);

const avisoMembro = computed(() => {
    if (!candidatoSelecionado.value) {
        return '';
    }

    return candidatoSelecionado.value.deseja_ser_membro
        ? 'Ao registrar, a ficha de membro será criada automaticamente com os dados desta ficha de batismo.'
        : 'Este candidato respondeu NÃO em "deseja se tornar membro" — o batismo será registrado, mas nenhuma ficha de membro será criada.';
});

function excluir(candidato: Candidato): void {
    void confirmDelete(
        `A ficha de batismo de ${candidato.nome} será removida.`,
        batismoRoutes.destroy.url(candidato.id),
        { preserveState: true },
    );
}

const opcoesDeTurma = computed(() => opcoesPorNome(props.turmas));
</script>

<template>
    <Head title="Batismo" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Batismo e "
            title-accent="novos membros"
            description="Turmas, aulas com lista de presença e o registro do batismo — que já cria a ficha de membro para quem quiser."
        >
            <template #actions>
                <button
                    v-if="pode('batismo.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="abrirNovaTurma"
                >
                    <GraduationCap class="size-4" />
                    Nova turma
                </button>
                <button
                    v-if="pode('batismo.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="
                        membroEscolhido = '';
                        modalMembro = true;
                    "
                >
                    <Link2 class="size-4" />
                    Inscrever membro
                </button>
                <Link
                    v-if="pode('batismo.cadastrar')"
                    :href="batismoRoutes.create.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                >
                    <UserPlus class="size-4" />
                    Novo candidato
                </Link>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Candidatos ativos"
                :value="String(estatisticas.ativos)"
                :icon="UsersRound"
                tone="primary"
                footer="Inscritos, em aulas ou aprovados"
            />
            <StatCard
                label="Batizados no ano"
                :value="String(estatisticas.batizados_no_ano)"
                :icon="Droplets"
                tone="info"
            />
            <StatCard
                label="Viraram membros"
                :value="String(estatisticas.viraram_membros)"
                :icon="UserPlus"
                tone="success"
            />
            <StatCard
                label="Membros por batismo"
                :value="String(estatisticas.membros_por_batismo)"
                :icon="Droplets"
                tone="purple"
                footer="Ativos com entrada por batismo"
            />
        </div>

        <!-- Turmas -->
        <section class="flex flex-col gap-3">
            <h2 class="adm-eyebrow">Turmas de batismo</h2>

            <div
                v-if="turmas.length === 0"
                class="adm-card p-8 text-center text-sm text-muted-foreground"
            >
                Nenhuma turma cadastrada ainda.
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link
                    v-for="turma in turmas"
                    :key="turma.id"
                    :href="turmasRoutes.show.url(turma.id)"
                    class="adm-card flex flex-col gap-3 p-5 transition-[transform,box-shadow] hover:-translate-y-0.5 hover:shadow-lg"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex flex-col gap-0.5">
                            <span class="adm-title text-sm">{{
                                turma.nome
                            }}</span>
                            <span class="text-[12px] text-muted-foreground">
                                {{
                                    turma.professor ?? 'Sem professor definido'
                                }}
                            </span>
                        </div>
                        <StatusTag :tone="turma.status_tom">
                            {{ turma.status_rotulo }}
                        </StatusTag>
                    </div>

                    <div
                        class="flex items-center justify-between gap-3 border-t border-dashed border-[color:var(--border-soft)] pt-3 text-[12.5px] text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <UsersRound class="size-3.5" />
                            {{ turma.candidatos_count }} candidato(s)
                        </span>
                        <span v-if="turma.data_inicio">
                            {{ formatarData(turma.data_inicio) }}
                            <template v-if="turma.data_fim">
                                — {{ formatarData(turma.data_fim) }}
                            </template>
                        </span>
                    </div>
                </Link>
            </div>
        </section>

        <!-- Candidatos -->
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
                        placeholder="Buscar candidato por nome..."
                        class="field-input pl-9"
                    />
                </div>

                <div class="xl:w-52">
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

                <div class="xl:w-48">
                    <SimpleSelect
                        v-model="filtros.turma_batismo_id"
                        :options="opcoesDeTurma"
                        allow-empty
                        empty-label="Todas as turmas"
                        placeholder="Todas as turmas"
                    />
                </div>

                <div class="xl:w-44">
                    <SimpleSelect
                        v-model="filtros.status"
                        :options="[...opcoes.status]"
                        allow-empty
                        empty-label="Todos os status"
                        placeholder="Todos os status"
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

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Candidato</th>
                            <th>Turma</th>
                            <th>Quer ser membro</th>
                            <th>Batismo</th>
                            <th>Status</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="candidato in candidatos.data"
                            :key="candidato.id"
                        >
                            <td>
                                <div class="flex flex-col">
                                    <span class="font-medium">{{
                                        candidato.nome
                                    }}</span>
                                    <span
                                        v-if="candidato.celular"
                                        class="text-[12px] text-muted-foreground"
                                    >
                                        {{
                                            formatarTelefone(candidato.celular)
                                        }}
                                    </span>
                                </div>
                            </td>
                            <td class="text-muted-foreground">
                                {{ candidato.turma_nome ?? '—' }}
                            </td>
                            <td>
                                <StatusTag
                                    :tone="
                                        candidato.deseja_ser_membro
                                            ? 'success'
                                            : 'neutral'
                                    "
                                >
                                    {{
                                        candidato.deseja_ser_membro
                                            ? 'SIM'
                                            : 'NÃO'
                                    }}
                                </StatusTag>
                            </td>
                            <td class="text-muted-foreground">
                                {{
                                    formatarData(candidato.batismo_data) || '—'
                                }}
                            </td>
                            <td>
                                <StatusTag :tone="candidato.status_tom">
                                    {{ candidato.status_rotulo }}
                                </StatusTag>
                            </td>
                            <td>
                                <div
                                    class="flex items-center justify-end gap-1"
                                >
                                    <button
                                        v-if="
                                            pode('batismo.editar') &&
                                            candidato.status !== 'batizado'
                                        "
                                        type="button"
                                        title="Registrar batismo"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-info-soft hover:text-info"
                                        @click="abrirBatismo(candidato)"
                                    >
                                        <Droplets class="size-4" />
                                    </button>
                                    <a
                                        :href="
                                            batismoRoutes.ficha.url(
                                                candidato.id,
                                            )
                                        "
                                        title="Imprimir ficha"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                                    >
                                        <FileText class="size-4" />
                                    </a>
                                    <Link
                                        v-if="pode('batismo.editar')"
                                        :href="
                                            batismoRoutes.edit.url(candidato.id)
                                        "
                                        title="Editar ficha"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                                    >
                                        <Pencil class="size-4" />
                                    </Link>
                                    <button
                                        v-if="pode('batismo.deletar')"
                                        type="button"
                                        title="Excluir"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                                        @click="excluir(candidato)"
                                    >
                                        <Trash2 class="size-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="candidatos.data.length === 0">
                            <td colspan="6" class="py-14 text-center">
                                <Droplets
                                    class="mx-auto mb-3 size-8 text-muted-foreground/40"
                                />
                                <p class="font-medium">
                                    Nenhum candidato encontrado
                                </p>
                                <p
                                    class="mt-1 text-[13px] text-muted-foreground"
                                >
                                    Ajuste a busca ou os filtros para ver outros
                                    resultados.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Paginacao
                :links="candidatos.links"
                :de="candidatos.from"
                :ate="candidatos.to"
                :total="candidatos.total"
            />

            <div
                v-if="carregando"
                class="border-t border-[color:var(--border-soft)] px-4 py-2 text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
            >
                Carregando...
            </div>
        </section>
    </div>

    <!-- Modal: inscrever membro já cadastrado -->
    <Modal
        :open="modalMembro"
        titulo="Inscrever membro já cadastrado"
        eyebrow="Batismo"
        @close="modalMembro = false"
    >
        <p class="mb-4 text-[13px] text-muted-foreground">
            A ficha de batismo virá preenchida com o cadastro da pessoa, e o
            batismo será registrado na ficha dela — sem duplicar dados.
        </p>

        <label class="field-label">Membro</label>
        <div class="mt-1">
            <SearchableSelect
                v-model="membroEscolhido"
                :options="membros_sem_candidatura"
                placeholder="Buscar pelo nome..."
            />
        </div>
        <p
            v-if="membros_sem_candidatura.length === 0"
            class="mt-2 text-[12.5px] text-muted-foreground"
        >
            Todos os membros já têm uma ficha de batismo.
        </p>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalMembro = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="membroEscolhido === ''"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="inscreverMembro"
            >
                Abrir ficha
            </button>
        </template>
    </Modal>

    <!-- Modal: nova turma -->
    <Modal
        :open="modalTurma"
        title="Nova turma de batismo"
        eyebrow="Aulas e presença"
        max-width="lg"
        @close="modalTurma = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarTurma">
            <CampoTexto
                v-model="formTurma.nome"
                label="Nome da turma"
                placeholder="Turma 2026.1"
                :error="formTurma.errors.nome"
            />

            <div>
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="formTurma.congregacao_id"
                    :congregacoes="congregacoes"
                    class="mt-1"
                />
                <InputError :message="formTurma.errors.congregacao_id" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoData
                    v-model="formTurma.data_inicio"
                    label="Início"
                    :error="formTurma.errors.data_inicio"
                />
                <CampoData
                    v-model="formTurma.data_fim"
                    label="Término"
                    :error="formTurma.errors.data_fim"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="formTurma.professor"
                    label="Professor"
                    :error="formTurma.errors.professor"
                />
                <CampoSelect
                    v-model="formTurma.status"
                    label="Situação"
                    :opcoes="opcoes.status_turma"
                    :rotulo-vazio="null"
                    :error="formTurma.errors.status"
                />
            </div>

            <CampoArea
                v-model="formTurma.observacoes"
                label="Observações"
                :error="formTurma.errors.observacoes"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalTurma = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formTurma.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarTurma"
            >
                {{ formTurma.processing ? 'Criando...' : 'Criar turma' }}
            </button>
        </template>
    </Modal>

    <!-- Modal: registrar batismo -->
    <Modal
        :open="modalBatismo"
        title="Registrar batismo"
        :eyebrow="candidatoSelecionado?.nome"
        max-width="lg"
        @close="modalBatismo = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarBatismo">
            <p
                class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                {{ avisoMembro }}
            </p>

            <!-- Sem campo próprio: o CPF vem da ficha do candidato, não é -->
            <!-- digitado aqui. O conflito (ConflitoDeCpf) chega em errors.cpf -->
            <!-- e precisa aparecer mesmo sem um input para ancorar. -->
            <InputError :message="erroCpfBatismo" />

            <CampoTexto
                v-model="formBatismo.batismo_local"
                label="Local do batismo"
                placeholder="Templo principal, Rio Cuiabá..."
                :error="formBatismo.errors.batismo_local"
            />
            <CampoData
                v-model="formBatismo.batismo_data"
                label="Data do batismo"
                :error="formBatismo.errors.batismo_data"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalBatismo = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formBatismo.processing"
                class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarBatismo"
            >
                <Plus class="size-4" />
                {{ formBatismo.processing ? 'Registrando...' : 'Registrar' }}
            </button>
        </template>
    </Modal>
</template>
