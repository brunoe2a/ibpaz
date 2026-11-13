<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    FileSpreadsheet,
    History,
    LogOut,
    Trash2,
    UserPlus,
    UsersRound,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { hojeIso } from '@/lib/datas';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import VitrineNoSite from '@/components/departamentos/VitrineNoSite.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarTelefone } from '@/lib/mascaras';
import * as departamentosRoutes from '@/routes/departamentos';
import * as participantesRoutes from '@/routes/departamentos/participantes';
import * as membrosRoutes from '@/routes/membros';

type Participante = {
    id: number;
    membro_id: number;
    nome: string | null;
    celular: string | null;
    funcao: string | null;
    data_entrada: string;
    data_saida: string | null;
    ativo: boolean;
    status_membro: string | null;
    status_tom: string | null;
};

const props = defineProps<{
    departamento: {
        id: number;
        nome: string;
        descricao: string | null;
        congregacao_nome: string | null;
        ativo: boolean;
        lideres: {
            id: number;
            nome: string;
            membro_id: number | null;
            cargo: string | null;
        }[];
        exibir_no_site: boolean;
        site_rotulo: string | null;
        site_publico: string | null;
        site_lema: string | null;
        site_horario: string | null;
        site_descricao: string | null;
        site_ordem: number;
        site_imagem_url: string | null;
    };
    participantes: Participante[];
    membros: { value: string; label: string }[];
    pode_gerenciar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Departamentos', href: '/departamentos' },
            { title: 'Departamento', href: '/departamentos' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const ativos = computed(() => props.participantes.filter((p) => p.ativo));
const saidas = computed(() => props.participantes.filter((p) => !p.ativo));

// ------------------------------------------------------ Novo participante
const modalParticipante = ref(false);

const formParticipante = useForm({
    membro_id: null as string | null,
    data_entrada: hojeIso(),
    funcao: null as string | null,
});

function abrirParticipante(): void {
    formParticipante.reset();
    formParticipante.clearErrors();
    formParticipante.data_entrada = hojeIso();
    modalParticipante.value = true;
}

function salvarParticipante(): void {
    formParticipante.post(
        participantesRoutes.store.url(props.departamento.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                modalParticipante.value = false;
            },
            onError: () => toastError('Confira os campos destacados.'),
        },
    );
}

// --------------------------------------------------------------- Saída
const participanteSaindo = ref<Participante | null>(null);

const formSaida = useForm({
    data_saida: hojeIso(),
});

function abrirSaida(participante: Participante): void {
    participanteSaindo.value = participante;
    formSaida.clearErrors();
    formSaida.data_saida = hojeIso();
}

function salvarSaida(): void {
    if (!participanteSaindo.value) {
        return;
    }

    formSaida.post(
        participantesRoutes.saida.url({
            departamento: props.departamento.id,
            participante: participanteSaindo.value.id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                participanteSaindo.value = null;
            },
            onError: () => toastError('Confira a data informada.'),
        },
    );
}

function excluirDepartamento(): void {
    void confirmDelete(
        props.participantes.length > 0
            ? `${props.departamento.nome} tem histórico de participantes e será inativado, não excluído.`
            : `O departamento ${props.departamento.nome} será removido.`,
        departamentosRoutes.destroy.url(props.departamento.id),
    );
}
</script>

<template>
    <Head :title="departamento.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="departamento.nome"
            :description="
                departamento.descricao ??
                `Departamento de ${departamento.congregacao_nome ?? 'IBPaz'}`
            "
            eyebrow="Departamento"
        >
            <template #actions>
                <Link
                    :href="departamentosRoutes.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
                <a
                    :href="departamentosRoutes.exportar.url(departamento.id)"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <FileSpreadsheet class="size-4" />
                    Exportar Excel
                </a>
                <button
                    v-if="pode_gerenciar"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirParticipante"
                >
                    <UserPlus class="size-4" />
                    Adicionar participante
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Participantes ativos"
                :value="String(ativos.length)"
                :icon="UsersRound"
                tone="primary"
            />
            <StatCard
                label="Já passaram"
                :value="String(saidas.length)"
                :icon="History"
                tone="info"
                footer="Histórico preservado"
            />
            <StatCard
                label="Liderança"
                :value="String(departamento.lideres.length)"
                :icon="UsersRound"
                tone="purple"
                :footer="
                    departamento.lideres.map((l) => l.nome).join(', ') ||
                    'Sem liderança definida'
                "
            />
            <StatCard
                label="Situação"
                :value="departamento.ativo ? 'Ativo' : 'Inativo'"
                :icon="UsersRound"
                :tone="departamento.ativo ? 'success' : 'danger'"
            />
        </div>

        <VitrineNoSite
            v-if="
                pode('departamentos.editar') || pode('departamentos.visualizar')
            "
            :departamento="departamento"
            :editavel="pode_gerenciar"
        />

        <!-- Participantes ativos -->
        <section class="adm-card overflow-hidden">
            <header
                class="flex items-center gap-2 border-b border-[color:var(--border-soft)] px-4 py-3"
            >
                <UsersRound class="size-4 text-primary" />
                <h2 class="adm-title text-sm">Participantes</h2>
                <span
                    class="ml-auto font-mono text-[10.5px] text-muted-foreground"
                >
                    {{ ativos.length }}
                </span>
            </header>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Membro</th>
                            <th>Função</th>
                            <th>Celular</th>
                            <th>Entrada</th>
                            <th>Status</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="participante in ativos"
                            :key="participante.id"
                        >
                            <td>
                                <Link
                                    :href="
                                        membrosRoutes.show.url(
                                            participante.membro_id,
                                        )
                                    "
                                    class="font-medium hover:text-primary"
                                >
                                    {{ participante.nome }}
                                </Link>
                            </td>
                            <td class="text-muted-foreground">
                                {{ participante.funcao ?? '—' }}
                            </td>
                            <td class="text-muted-foreground">
                                {{
                                    formatarTelefone(participante.celular) ||
                                    '—'
                                }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ formatarData(participante.data_entrada) }}
                            </td>
                            <td>
                                <StatusTag
                                    :tone="participante.status_tom ?? 'neutral'"
                                >
                                    {{ participante.status_membro ?? '—' }}
                                </StatusTag>
                            </td>
                            <td class="text-right">
                                <MenuDeAcoes v-if="pode_gerenciar">
                                    <ItemDeAcao
                                        :icone="LogOut"
                                        rotulo="Registrar saída"
                                        @selecionar="abrirSaida(participante)"
                                    />
                                </MenuDeAcoes>
                            </td>
                        </tr>

                        <tr v-if="ativos.length === 0">
                            <td colspan="6" class="py-12 text-center">
                                <UsersRound
                                    class="mx-auto mb-3 size-7 text-muted-foreground/40"
                                />
                                <p class="text-[13px] text-muted-foreground">
                                    Nenhum participante ativo neste
                                    departamento.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Histórico de saídas -->
        <section v-if="saidas.length > 0" class="adm-card overflow-hidden">
            <header
                class="flex items-center gap-2 border-b border-[color:var(--border-soft)] px-4 py-3"
            >
                <History class="size-4 text-muted-foreground" />
                <h2 class="adm-title text-sm">Já passaram pelo departamento</h2>
                <span
                    class="ml-auto font-mono text-[10.5px] text-muted-foreground"
                >
                    {{ saidas.length }}
                </span>
            </header>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Membro</th>
                            <th>Função</th>
                            <th>Entrada</th>
                            <th>Saída</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="participante in saidas"
                            :key="participante.id"
                        >
                            <td>
                                <Link
                                    :href="
                                        membrosRoutes.show.url(
                                            participante.membro_id,
                                        )
                                    "
                                    class="hover:text-primary"
                                >
                                    {{ participante.nome }}
                                </Link>
                            </td>
                            <td class="text-muted-foreground">
                                {{ participante.funcao ?? '—' }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ formatarData(participante.data_entrada) }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ formatarData(participante.data_saida) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div v-if="pode('departamentos.deletar')" class="flex justify-end">
            <button
                type="button"
                class="inline-flex items-center gap-1.5 text-[12.5px] font-medium text-destructive"
                @click="excluirDepartamento"
            >
                <Trash2 class="size-3.5" />
                Remover departamento
            </button>
        </div>
    </div>

    <!-- Modal: adicionar participante -->
    <Modal
        :open="modalParticipante"
        title="Adicionar participante"
        :eyebrow="departamento.nome"
        @close="modalParticipante = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarParticipante">
            <CampoSelect
                v-model="formParticipante.membro_id"
                label="Membro"
                :opcoes="membros"
                rotulo-vazio="Selecione o membro"
                :error="formParticipante.errors.membro_id"
            />
            <CampoData
                v-model="formParticipante.data_entrada"
                label="Data de entrada"
                :error="formParticipante.errors.data_entrada"
            />
            <CampoTexto
                v-model="formParticipante.funcao"
                label="Função (opcional)"
                placeholder="Vocalista, professor, tesoureiro..."
                :error="formParticipante.errors.funcao"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalParticipante = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formParticipante.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarParticipante"
            >
                {{ formParticipante.processing ? 'Salvando...' : 'Adicionar' }}
            </button>
        </template>
    </Modal>

    <!-- Modal: registrar saída -->
    <Modal
        :open="participanteSaindo !== null"
        title="Registrar saída"
        :eyebrow="participanteSaindo?.nome ?? ''"
        @close="participanteSaindo = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarSaida">
            <CampoData
                v-model="formSaida.data_saida"
                label="Data de saída"
                :error="formSaida.errors.data_saida"
            />
            <p
                class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                O vínculo não é apagado — ele passa para o histórico do
                departamento e do membro.
            </p>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="participanteSaindo = null"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formSaida.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarSaida"
            >
                {{ formSaida.processing ? 'Salvando...' : 'Registrar saída' }}
            </button>
        </template>
    </Modal>
</template>
