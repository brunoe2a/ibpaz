<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarClock,
    CheckCircle2,
    ListChecks,
    Plus,
    Search,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import CampoFormTarefa from '@/components/tarefas/CamposDaTarefa.vue';
import type { OpcoesDaTarefa } from '@/components/tarefas/CamposDaTarefa.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as tarefasRoutes from '@/routes/tarefas';

type Tarefa = {
    id: number;
    titulo: string;
    status: string;
    status_rotulo: string;
    status_tom: string;
    prioridade_rotulo: string;
    prazo: string | null;
    atrasada: boolean;
    responsavel_nome: string | null;
    departamento_nome: string | null;
};

const props = defineProps<{
    tarefas: Tarefa[];
    filtros: { busca: string; visao: string; minhas: string; status: string };
    estatisticas: {
        minhas: number;
        atrasadas: number;
        semana: number;
        concluidas_no_mes: number;
    };
    opcoes: OpcoesDaTarefa;
    nova: {
        origem_tipo: string;
        origem_id: number;
        titulo: string;
        congregacao_id: number;
    } | null;
    colunas: { value: string; label: string }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Tarefas', href: '/tarefas' }] },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const { filtros, carregando } = useFiltrosListagem(
    tarefasRoutes.index.url(),
    { ...props.filtros },
    { only: ['tarefas', 'filtros', 'estatisticas'] },
);

const quadro = computed(() =>
    props.colunas
        .filter((coluna) => coluna.value !== 'cancelada')
        .map((coluna) => ({
            ...coluna,
            itens: props.tarefas.filter((t) => t.status === coluna.value),
        })),
);

function mover(tarefa: Tarefa, status: string | null): void {
    if (status && status !== tarefa.status) {
        router.post(
            tarefasRoutes.status.url(tarefa.id),
            { status },
            { preserveScroll: true, preserveState: true },
        );
    }
}

const modal = ref(false);

const form = useForm({
    congregacao_id:
        props.nova?.congregacao_id ?? props.opcoes.congregacao_padrao,
    titulo: props.nova?.titulo ?? '',
    descricao: null as string | null,
    tipo: 'administrativa' as string | null,
    prioridade: 'media' as string | null,
    prazo: null as string | null,
    responsavel_id: null as string | null,
    departamento_id: null as string | null,
    recorrencia: null as string | null,
    origem_tipo: props.nova?.origem_tipo ?? null,
    origem_id: props.nova?.origem_id ?? null,
});

function salvar(): void {
    form.post(tarefasRoutes.store.url(), {
        onError: () => toastError('Confira os campos destacados.'),
    });
}

onMounted(() => {
    modal.value = props.nova !== null;
});
</script>

<template>
    <Head title="Tarefas" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Tarefas da "
            title-accent="igreja"
            description="O que precisa ser feito, por quem e até quando."
        >
            <template #actions>
                <button
                    v-if="pode('tarefas.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Nova tarefa
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Minhas abertas"
                :value="String(estatisticas.minhas)"
                :icon="ListChecks"
                tone="primary"
            />
            <StatCard
                label="Atrasadas"
                :value="String(estatisticas.atrasadas)"
                :icon="AlertTriangle"
                :tone="estatisticas.atrasadas > 0 ? 'danger' : 'success'"
            />
            <StatCard
                label="Para esta semana"
                :value="String(estatisticas.semana)"
                :icon="CalendarClock"
                tone="warning"
            />
            <StatCard
                label="Concluídas no mês"
                :value="String(estatisticas.concluidas_no_mes)"
                :icon="CheckCircle2"
                tone="success"
            />
        </div>

        <section
            class="adm-card flex flex-col gap-3 p-4 lg:flex-row lg:items-center"
        >
            <div class="relative flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="filtros.busca"
                    type="search"
                    placeholder="Buscar tarefa..."
                    class="field-input pl-9"
                />
            </div>

            <div class="lg:w-44">
                <SimpleSelect
                    :model-value="filtros.status"
                    :options="colunas"
                    allow-empty
                    empty-label="Todos os status"
                    placeholder="Todos os status"
                    @update:model-value="filtros.status = $event"
                />
            </div>

            <button
                type="button"
                class="rounded-[10px] px-3 py-2 text-[13px] font-medium"
                :class="
                    filtros.minhas === '1'
                        ? 'bg-primary text-primary-foreground'
                        : 'border border-border text-muted-foreground'
                "
                @click="filtros.minhas = filtros.minhas === '1' ? '' : '1'"
            >
                Só as minhas
            </button>

            <div class="flex gap-1">
                <button
                    v-for="visao in [
                        { valor: 'lista', rotulo: 'Lista' },
                        { valor: 'quadro', rotulo: 'Quadro' },
                    ]"
                    :key="visao.valor"
                    type="button"
                    class="rounded-[10px] px-3 py-2 text-[13px] font-medium"
                    :class="
                        filtros.visao === visao.valor
                            ? 'bg-primary text-primary-foreground'
                            : 'border border-border text-muted-foreground'
                    "
                    @click="filtros.visao = visao.valor"
                >
                    {{ visao.rotulo }}
                </button>
            </div>
        </section>

        <section
            v-if="filtros.visao === 'lista'"
            class="adm-card overflow-hidden"
            :class="{ 'opacity-60': carregando }"
        >
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Tarefa</th>
                            <th>Responsável</th>
                            <th>Prazo</th>
                            <th>Prioridade</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="tarefa in tarefas" :key="tarefa.id">
                            <td>
                                <Link
                                    :href="tarefasRoutes.show.url(tarefa.id)"
                                    class="font-medium hover:text-primary"
                                >
                                    {{ tarefa.titulo }}
                                </Link>
                            </td>
                            <td>{{ tarefa.responsavel_nome ?? '—' }}</td>
                            <td
                                :class="{
                                    'font-medium text-destructive':
                                        tarefa.atrasada,
                                }"
                            >
                                {{ formatarData(tarefa.prazo) || '—' }}
                            </td>
                            <td>{{ tarefa.prioridade_rotulo }}</td>
                            <td>
                                <StatusTag :tone="tarefa.status_tom">
                                    {{ tarefa.status_rotulo }}
                                </StatusTag>
                            </td>
                        </tr>
                        <tr v-if="tarefas.length === 0">
                            <td
                                colspan="5"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma tarefa por aqui.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div v-else class="grid gap-4 lg:grid-cols-3">
            <section
                v-for="coluna in quadro"
                :key="coluna.value"
                class="adm-card flex flex-col gap-3 p-4"
            >
                <p class="adm-eyebrow">
                    {{ coluna.label }} · {{ coluna.itens.length }}
                </p>

                <article
                    v-for="tarefa in coluna.itens"
                    :key="tarefa.id"
                    class="flex flex-col gap-2 rounded-[10px] border border-border p-3"
                >
                    <Link
                        :href="tarefasRoutes.show.url(tarefa.id)"
                        class="text-sm font-medium hover:text-primary"
                    >
                        {{ tarefa.titulo }}
                    </Link>
                    <p class="text-xs text-muted-foreground">
                        {{ tarefa.responsavel_nome ?? 'Sem responsável' }}
                        <span
                            v-if="tarefa.prazo"
                            :class="{ 'text-destructive': tarefa.atrasada }"
                        >
                            · {{ formatarData(tarefa.prazo) }}
                        </span>
                    </p>
                    <CampoSelect
                        :model-value="tarefa.status"
                        label="Mover para"
                        :opcoes="colunas"
                        :rotulo-vazio="null"
                        @update:model-value="mover(tarefa, $event)"
                    />
                </article>
            </section>
        </div>
    </div>

    <Modal
        :open="modal"
        title="Nova tarefa"
        max-width="2xl"
        @close="modal = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoFormTarefa :form="form" :opcoes="opcoes" com-recorrencia />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Criar tarefa
            </button>
        </form>
    </Modal>
</template>
