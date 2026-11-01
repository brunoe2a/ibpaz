<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CalendarPlus,
    Check,
    ClipboardCheck,
    Droplets,
    Pencil,
    Trash2,
    UsersRound,
} from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { hojeIso } from '@/lib/datas';
import TurmaFormModal from '@/components/batismo/TurmaFormModal.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as turmasRoutes from '@/routes/turmas-batismo';
// O Wayfinder gera namespaces aninhados em pastas próprias, não como
// propriedade do índice do pai — daí o import separado.
import * as aulasRoutes from '@/routes/turmas-batismo/aulas';

type Aula = { id: number; data: string; tema: string };

type CandidatoDaTurma = {
    id: number;
    nome: string;
    status: string;
    status_rotulo: string;
    status_tom: string;
    deseja_ser_membro: boolean;
    membro_id: number | null;
    presencas: Record<number, boolean>;
    percentual_presenca: number | null;
};

const props = defineProps<{
    turma: {
        id: number;
        nome: string;
        congregacao_id: number | null;
        congregacao_nome: string | null;
        professor: string | null;
        data_inicio: string | null;
        data_fim: string | null;
        status: string;
        status_rotulo: string;
        status_tom: string;
        observacoes: string | null;
    };
    aulas: Aula[];
    candidatos: CandidatoDaTurma[];
    congregacoes: OpcaoCongregacao[];
    opcoes: { status_turma: { value: string; label: string }[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Batismo', href: '/batismo' },
            { title: 'Turma', href: '/batismo' },
        ],
    },
});

const { pode } = usePermissoes();
const modalEdicao = ref(false);
const { confirmDelete, confirmAction, toastError } = useSwal();

const presencaMedia = computed(() => {
    const comPercentual = props.candidatos.filter(
        (c) => c.percentual_presenca !== null,
    );

    if (comPercentual.length === 0) {
        return null;
    }

    const soma = comPercentual.reduce(
        (total, c) => total + (c.percentual_presenca ?? 0),
        0,
    );

    return Math.round((soma / comPercentual.length) * 10) / 10;
});

// ---------------------------------------------------------------- Aulas
const modalAula = ref(false);

const formAula = useForm({
    data_aula: hojeIso(),
    tema: '',
});

function abrirNovaAula(): void {
    formAula.clearErrors();
    formAula.data_aula = hojeIso();
    formAula.tema = '';
    modalAula.value = true;
}

function salvarAula(): void {
    formAula.post(aulasRoutes.store.url(props.turma.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalAula.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

function removerTurma(): void {
    void confirmDelete(
        `A turma ${props.turma.nome} será removida.`,
        turmasRoutes.destroy.url(props.turma.id),
    );
}

function removerAula(aula: Aula): void {
    void confirmDelete(
        `A aula "${aula.tema}" e as presenças registradas nela serão removidas.`,
        aulasRoutes.destroy.url({ turma: props.turma.id, aula: aula.id }),
        { preserveState: true },
    );
}

// -------------------------------------------------------------- Chamada
/**
 * A chamada é feita por aula: escolhe-se a coluna e marcam-se os presentes.
 * O rascunho vive aqui até ser enviado, para não disparar uma requisição por
 * clique numa turma de 30 candidatos.
 */
const aulaEmChamada = ref<Aula | null>(null);
const rascunhoChamada = reactive<Record<number, boolean>>({});
const enviandoChamada = ref(false);

function abrirChamada(aula: Aula): void {
    aulaEmChamada.value = aula;

    for (const candidato of props.candidatos) {
        rascunhoChamada[candidato.id] = candidato.presencas[aula.id] ?? false;
    }
}

function marcarTodos(valor: boolean): void {
    for (const candidato of props.candidatos) {
        rascunhoChamada[candidato.id] = valor;
    }
}

function enviarChamada(): void {
    if (!aulaEmChamada.value) {
        return;
    }

    enviandoChamada.value = true;

    router.post(
        turmasRoutes.chamada.url({
            turma: props.turma.id,
            aula: aulaEmChamada.value.id,
        }),
        { presencas: { ...rascunhoChamada } },
        {
            preserveScroll: true,
            onFinish: () => {
                enviandoChamada.value = false;
                aulaEmChamada.value = null;
            },
        },
    );
}

// ------------------------------------------------------- Batismo em lote
const modalBatismo = ref(false);
const selecionados = ref<number[]>([]);

const formBatismo = useForm({
    batismo_local: '',
    batismo_data: hojeIso(),
    candidatos: [] as number[],
});

const batizaveis = computed(() =>
    props.candidatos.filter((c) => c.status !== 'batizado'),
);

function abrirBatismoEmLote(): void {
    if (batizaveis.value.length === 0) {
        void confirmAction(
            'Nada a batizar',
            'Todos os candidatos desta turma já foram batizados.',
            'Entendi',
        );

        return;
    }

    selecionados.value = batizaveis.value.map((c) => c.id);
    formBatismo.clearErrors();
    formBatismo.batismo_local = '';
    formBatismo.batismo_data = hojeIso();
    modalBatismo.value = true;
}

function alternarSelecao(id: number): void {
    const indice = selecionados.value.indexOf(id);

    if (indice === -1) {
        selecionados.value.push(id);
    } else {
        selecionados.value.splice(indice, 1);
    }
}

function salvarBatismoEmLote(): void {
    formBatismo.candidatos = [...selecionados.value];

    formBatismo.post(turmasRoutes.batizar.url(props.turma.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalBatismo.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

const quantosViramMembros = computed(
    () =>
        batizaveis.value.filter(
            (c) => selecionados.value.includes(c.id) && c.deseja_ser_membro,
        ).length,
);
</script>

<template>
    <Head :title="turma.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="turma.nome"
            :description="`${turma.professor ?? 'Sem professor definido'} · ${turma.congregacao_nome ?? 'Sem congregação'}`"
            eyebrow="Turma de batismo"
        >
            <template #actions>
                <Link
                    href="/batismo"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
                <button
                    v-if="pode('batismo.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="abrirNovaAula"
                >
                    <CalendarPlus class="size-4" />
                    Nova aula
                </button>
                <button
                    v-if="pode('batismo.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirBatismoEmLote"
                >
                    <Droplets class="size-4" />
                    Batizar turma
                </button>
                <button
                    v-if="pode('batismo.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="modalEdicao = true"
                >
                    <Pencil class="size-4" />
                    Editar turma
                </button>
                <!-- O controller recusa turma com candidatos: o botão só aparece quando a exclusão é possível. -->
                <button
                    v-if="pode('batismo.deletar') && candidatos.length === 0"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-destructive/30 px-4 py-2.5 text-sm font-medium text-destructive transition-colors hover:bg-destructive/10"
                    @click="removerTurma"
                >
                    <Trash2 class="size-4" />
                    Remover turma
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Candidatos"
                :value="String(candidatos.length)"
                :icon="UsersRound"
                tone="primary"
            />
            <StatCard
                label="Aulas"
                :value="String(aulas.length)"
                :icon="ClipboardCheck"
                tone="info"
            />
            <StatCard
                label="Presença média"
                :value="presencaMedia === null ? '—' : String(presencaMedia)"
                unit="%"
                :icon="Check"
                tone="success"
            />
            <StatCard
                label="Situação"
                :value="turma.status_rotulo"
                :icon="Droplets"
                :tone="turma.status === 'aberta' ? 'success' : 'warning'"
                :footer="
                    turma.data_inicio
                        ? `Início em ${formatarData(turma.data_inicio)}`
                        : undefined
                "
            />
        </div>

        <!-- Aulas -->
        <section class="adm-card p-5">
            <h2 class="adm-eyebrow mb-3">Aulas da turma</h2>

            <p
                v-if="aulas.length === 0"
                class="text-[13px] text-muted-foreground"
            >
                Nenhuma aula cadastrada. Adicione a primeira para poder fazer a
                chamada.
            </p>

            <div v-else class="flex flex-wrap gap-2">
                <div
                    v-for="aula in aulas"
                    :key="aula.id"
                    class="flex items-center gap-2 rounded-[10px] border border-border px-3 py-2"
                >
                    <button
                        type="button"
                        class="flex flex-col items-start text-left"
                        :disabled="!pode('batismo.editar')"
                        @click="abrirChamada(aula)"
                    >
                        <span class="text-[13px] font-medium">{{
                            aula.tema
                        }}</span>
                        <span
                            class="font-mono text-[10.5px] text-muted-foreground"
                        >
                            {{ formatarData(aula.data) }}
                        </span>
                    </button>
                    <MenuDeAcoes v-if="pode('batismo.editar')">
                        <ItemDeAcao
                            :icone="Trash2"
                            rotulo="Remover aula"
                            destrutivo
                            @selecionar="removerAula(aula)"
                        />
                    </MenuDeAcoes>
                </div>
            </div>

            <p
                v-if="aulas.length > 0 && pode('batismo.editar')"
                class="mt-3 text-[12px] text-muted-foreground"
            >
                Clique em uma aula para abrir a lista de presença.
            </p>
        </section>

        <!-- Candidatos e presenças -->
        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Candidato</th>
                            <th>Quer ser membro</th>
                            <th
                                v-for="aula in aulas"
                                :key="aula.id"
                                class="text-center"
                            >
                                {{ formatarData(aula.data).slice(0, 5) }}
                            </th>
                            <th class="text-center">Presença</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="candidato in candidatos" :key="candidato.id">
                            <td class="font-medium">{{ candidato.nome }}</td>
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
                            <td
                                v-for="aula in aulas"
                                :key="aula.id"
                                class="text-center"
                            >
                                <Check
                                    v-if="candidato.presencas[aula.id]"
                                    class="mx-auto size-4 text-success"
                                />
                                <span v-else class="text-muted-foreground/40"
                                    >—</span
                                >
                            </td>
                            <td class="text-center font-medium">
                                {{
                                    candidato.percentual_presenca === null
                                        ? '—'
                                        : `${candidato.percentual_presenca}%`
                                }}
                            </td>
                            <td>
                                <StatusTag :tone="candidato.status_tom">
                                    {{ candidato.status_rotulo }}
                                </StatusTag>
                            </td>
                        </tr>

                        <tr v-if="candidatos.length === 0">
                            <td
                                :colspan="4 + aulas.length"
                                class="py-14 text-center"
                            >
                                <UsersRound
                                    class="mx-auto mb-3 size-8 text-muted-foreground/40"
                                />
                                <p class="font-medium">
                                    Nenhum candidato matriculado
                                </p>
                                <p
                                    class="mt-1 text-[13px] text-muted-foreground"
                                >
                                    Cadastre um candidato e escolha esta turma
                                    na ficha dele.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <!-- Modal: nova aula -->
    <Modal
        :open="modalAula"
        title="Nova aula"
        :eyebrow="turma.nome"
        @close="modalAula = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarAula">
            <CampoData
                v-model="formAula.data_aula"
                label="Data da aula"
                :error="formAula.errors.data_aula"
            />
            <CampoTexto
                v-model="formAula.tema"
                label="Tema"
                placeholder="O significado do batismo"
                :error="formAula.errors.tema"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalAula = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formAula.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarAula"
            >
                {{ formAula.processing ? 'Salvando...' : 'Adicionar' }}
            </button>
        </template>
    </Modal>

    <!-- Modal: chamada -->
    <Modal
        :open="aulaEmChamada !== null"
        title="Lista de presença"
        :eyebrow="
            aulaEmChamada
                ? `${aulaEmChamada.tema} · ${formatarData(aulaEmChamada.data)}`
                : ''
        "
        max-width="lg"
        @close="aulaEmChamada = null"
    >
        <div class="mb-3 flex items-center justify-between gap-3">
            <span class="text-[12.5px] text-muted-foreground">
                {{ candidatos.length }} candidato(s)
            </span>
            <div class="flex gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-border px-3 py-1.5 text-[12px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="marcarTodos(true)"
                >
                    Marcar todos
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-border px-3 py-1.5 text-[12px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="marcarTodos(false)"
                >
                    Limpar
                </button>
            </div>
        </div>

        <ul class="flex max-h-[50vh] flex-col gap-1 overflow-y-auto">
            <li v-for="candidato in candidatos" :key="candidato.id">
                <label
                    class="flex cursor-pointer items-center gap-3 rounded-[10px] px-3 py-2.5 transition-colors hover:bg-secondary"
                >
                    <input
                        v-model="rascunhoChamada[candidato.id]"
                        type="checkbox"
                        class="size-4 rounded border-border accent-[var(--primary)]"
                    />
                    <span class="text-sm">{{ candidato.nome }}</span>
                </label>
            </li>
        </ul>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="aulaEmChamada = null"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="enviandoChamada"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="enviarChamada"
            >
                {{ enviandoChamada ? 'Salvando...' : 'Salvar chamada' }}
            </button>
        </template>
    </Modal>

    <!-- Modal: batismo em lote -->
    <Modal
        :open="modalBatismo"
        title="Batizar turma"
        :eyebrow="turma.nome"
        max-width="lg"
        @close="modalBatismo = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarBatismoEmLote">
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

            <div>
                <p class="field-label mb-2">Quem será batizado</p>
                <ul class="flex max-h-[32vh] flex-col gap-1 overflow-y-auto">
                    <li v-for="candidato in batizaveis" :key="candidato.id">
                        <label
                            class="flex cursor-pointer items-center justify-between gap-3 rounded-[10px] px-3 py-2 transition-colors hover:bg-secondary"
                        >
                            <span class="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    :checked="
                                        selecionados.includes(candidato.id)
                                    "
                                    class="size-4 rounded border-border accent-[var(--primary)]"
                                    @change="alternarSelecao(candidato.id)"
                                />
                                <span class="text-sm">{{
                                    candidato.nome
                                }}</span>
                            </span>
                            <StatusTag
                                :tone="
                                    candidato.deseja_ser_membro
                                        ? 'success'
                                        : 'neutral'
                                "
                            >
                                {{
                                    candidato.deseja_ser_membro
                                        ? 'vira membro'
                                        : 'só batismo'
                                }}
                            </StatusTag>
                        </label>
                    </li>
                </ul>
            </div>

            <p
                class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                {{ selecionados.length }} batismo(s) serão registrados ·
                {{ quantosViramMembros }} nova(s) ficha(s) de membro criada(s)
                automaticamente.
            </p>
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
                :disabled="formBatismo.processing || selecionados.length === 0"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarBatismoEmLote"
            >
                {{
                    formBatismo.processing
                        ? 'Registrando...'
                        : 'Registrar batismos'
                }}
            </button>
        </template>
    </Modal>

    <TurmaFormModal
        :open="modalEdicao"
        :turma="turma"
        :congregacoes="congregacoes"
        :status="opcoes.status_turma"
        @close="modalEdicao = false"
    />
</template>
