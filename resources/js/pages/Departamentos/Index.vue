<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    HeartHandshake,
    Pencil,
    Plus,
    Search,
    UserMinus,
    UsersRound,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import {
    SearchableSelect,
    SimpleSelect,
} from '@/components/ui/searchable-select';
import { OPCOES_DE_SITUACAO } from '@/lib/opcoes';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as departamentosRoutes from '@/routes/departamentos';

type Lider = { id: number; nome: string; membro_id: number | null };

type DepartamentoDaLista = {
    id: number;
    nome: string;
    descricao: string | null;
    congregacao_id: number;
    congregacao_nome: string | null;
    ativo: boolean;
    participantes_count: number;
    lideres: Lider[];
};

const props = defineProps<{
    departamentos: DepartamentoDaLista[];
    filtros: { busca: string; congregacao_id: string; status: string };
    congregacoes: OpcaoCongregacao[];
    membros: { value: string; label: string; congregacao_id: number }[];
    estatisticas: {
        ativos: number;
        total: number;
        participantes_distintos: number;
        membros_sem_departamento: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Departamentos', href: '/departamentos' }],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    departamentosRoutes.index.url(),
    { ...props.filtros },
    { only: ['departamentos', 'filtros', 'estatisticas'] },
);

function definirCongregacao(valor: number | null): void {
    filtros.congregacao_id = valor === null ? '' : String(valor);
}

// ------------------------------------------------------- Novo departamento
const modalAberto = ref(false);

const form = useForm({
    congregacao_id: null as number | null,
    nome: '',
    descricao: null as string | null,
    ativo: true,
    lideres: [{ membro_id: null as number | null, lider_nome_livre: '' }],
});

const emEdicao = ref<DepartamentoDaLista | null>(null);

function abrirNovo(): void {
    emEdicao.value = null;
    form.reset();
    form.clearErrors();
    form.lideres = [{ membro_id: null, lider_nome_livre: '' }];
    modalAberto.value = true;
}

/**
 * Edição do departamento — é por aqui que a liderança criada pelo seeder
 * (nomes soltos) passa a apontar para os membros cadastrados.
 */
function abrirEdicao(departamento: DepartamentoDaLista): void {
    emEdicao.value = departamento;
    form.clearErrors();
    form.congregacao_id = departamento.congregacao_id;
    form.nome = departamento.nome;
    form.descricao = departamento.descricao;
    form.ativo = departamento.ativo;
    form.lideres =
        departamento.lideres.length > 0
            ? departamento.lideres.map((lider) => ({
                  membro_id: lider.membro_id,
                  // Quem já está vinculado não precisa do nome livre; quem não
                  // está tem o nome do seeder para não se perder na conversão.
                  lider_nome_livre: lider.membro_id === null ? lider.nome : '',
              }))
            : [{ membro_id: null, lider_nome_livre: '' }];
    modalAberto.value = true;
}

/**
 * Membros da congregação escolhida no formulário.
 *
 * O líder tem de ser membro da mesma congregação do departamento — a regra é
 * validada no servidor, e aqui a lista já nem oferece os outros.
 */
const membrosDaCongregacao = computed(() =>
    props.membros.filter(
        (m) =>
            form.congregacao_id === null ||
            m.congregacao_id === form.congregacao_id,
    ),
);

/**
 * Vincular a um membro apaga o nome livre — os dois preenchidos deixariam a
 * tela mostrando um nome e o banco guardando outro.
 */
function definirLider(indice: number, valor: string): void {
    const lider = form.lideres[indice];

    lider.membro_id = valor === '' ? null : Number(valor);

    if (lider.membro_id !== null) {
        lider.lider_nome_livre = '';
    }
}

function adicionarLider(): void {
    form.lideres.push({ membro_id: null, lider_nome_livre: '' });
}

function removerLider(indice: number): void {
    form.lideres.splice(indice, 1);
}

function salvar(): void {
    const opcoes = {
        onSuccess: () => {
            modalAberto.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (emEdicao.value) {
        form.put(departamentosRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(departamentosRoutes.store.url(), opcoes);
    }
}
</script>

<template>
    <Head title="Departamentos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Departamentos da "
            title-accent="IBPaz"
            description="Quem lidera, quem participa e quem já passou por cada departamento. A saída preserva o histórico."
        >
            <template #actions>
                <button
                    v-if="pode('departamentos.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirNovo"
                >
                    <Plus class="size-4" />
                    Novo departamento
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Departamentos ativos"
                :value="String(estatisticas.ativos)"
                :icon="HeartHandshake"
                tone="primary"
                :footer="`${estatisticas.total} no total`"
            />
            <StatCard
                label="Participantes distintos"
                :value="String(estatisticas.participantes_distintos)"
                :icon="UsersRound"
                tone="success"
                footer="Membros em pelo menos um departamento"
            />
            <StatCard
                label="Membros sem departamento"
                :value="String(estatisticas.membros_sem_departamento)"
                :icon="UserMinus"
                tone="warning"
                footer="Oportunidade de convite"
            />
            <StatCard
                label="Total cadastrado"
                :value="String(estatisticas.total)"
                :icon="HeartHandshake"
                tone="info"
            />
        </div>

        <!-- Filtros -->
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
                    placeholder="Buscar departamento..."
                    class="field-input pl-9"
                />
            </div>

            <div class="lg:w-56">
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

            <div class="lg:w-40">
                <SimpleSelect
                    v-model="filtros.status"
                    :options="OPCOES_DE_SITUACAO"
                    allow-empty
                    empty-label="Todos"
                    placeholder="Todos"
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

        <!-- Cards dos departamentos -->
        <div
            v-if="departamentos.length === 0"
            class="adm-card p-14 text-center"
        >
            <HeartHandshake
                class="mx-auto mb-3 size-8 text-muted-foreground/40"
            />
            <p class="font-medium">Nenhum departamento encontrado</p>
            <p class="mt-1 text-[13px] text-muted-foreground">
                Ajuste a busca ou os filtros para ver outros resultados.
            </p>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link
                v-for="departamento in departamentos"
                :key="departamento.id"
                :href="departamentosRoutes.show.url(departamento.id)"
                class="adm-card flex flex-col gap-3 p-5 transition-[transform,box-shadow] hover:-translate-y-0.5 hover:shadow-lg"
            >
                <div class="flex items-start justify-between gap-3">
                    <h3 class="adm-title text-sm">{{ departamento.nome }}</h3>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <StatusTag
                            :tone="departamento.ativo ? 'success' : 'danger'"
                        >
                            {{ departamento.ativo ? 'Ativo' : 'Inativo' }}
                        </StatusTag>
                        <!--
                            O card inteiro é um link para o departamento; o
                            invólucro impede a navegação ao abrir o menu.
                        -->
                        <div
                            v-if="pode('departamentos.editar')"
                            @click.prevent.stop
                        >
                            <MenuDeAcoes>
                                <ItemDeAcao
                                    :icone="Pencil"
                                    rotulo="Editar departamento"
                                    @selecionar="abrirEdicao(departamento)"
                                />
                            </MenuDeAcoes>
                        </div>
                    </div>
                </div>

                <p
                    v-if="departamento.lideres.length > 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Liderança:
                    <span class="text-foreground">
                        {{ departamento.lideres.map((l) => l.nome).join(', ') }}
                    </span>
                </p>
                <p v-else class="text-[12.5px] text-muted-foreground">
                    Sem liderança definida
                </p>

                <div
                    class="mt-auto flex items-center justify-between gap-3 border-t border-dashed border-[color:var(--border-soft)] pt-3 text-[12.5px] text-muted-foreground"
                >
                    <span class="inline-flex items-center gap-1.5">
                        <UsersRound class="size-3.5" />
                        {{ departamento.participantes_count }} participante(s)
                    </span>
                    <span>{{ departamento.congregacao_nome }}</span>
                </div>
            </Link>
        </div>

        <p
            v-if="carregando"
            class="text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
        >
            Carregando...
        </p>
    </div>

    <Modal
        :open="modalAberto"
        :title="emEdicao ? 'Editar departamento' : 'Novo departamento'"
        eyebrow="Liderança e participantes"
        max-width="lg"
        @close="modalAberto = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome do departamento"
                :error="form.errors.nome"
            />

            <div>
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                    class="mt-1"
                />
                <InputError :message="form.errors.congregacao_id" />
            </div>

            <CampoArea
                v-model="form.descricao"
                label="Descrição"
                :error="form.errors.descricao"
            />

            <div>
                <div class="mb-2 flex items-center justify-between gap-3">
                    <span class="field-label">Liderança</span>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                        @click="adicionarLider"
                    >
                        <Plus class="size-3.5" />
                        Adicionar
                    </button>
                </div>

                <div class="flex flex-col gap-2">
                    <div
                        v-for="(lider, indice) in form.lideres"
                        :key="indice"
                        class="flex items-center gap-2"
                    >
                        <div class="min-w-0 flex-1">
                            <SearchableSelect
                                :model-value="
                                    lider.membro_id === null
                                        ? ''
                                        : String(lider.membro_id)
                                "
                                :options="membrosDaCongregacao"
                                allow-empty
                                empty-label="Não é membro cadastrado"
                                placeholder="Escolher membro..."
                                @update:model-value="
                                    definirLider(indice, $event)
                                "
                            />
                        </div>
                        <input
                            v-if="lider.membro_id === null"
                            v-model="lider.lider_nome_livre"
                            type="text"
                            placeholder="Nome do líder (fora do cadastro)"
                            class="field-input min-w-0 flex-1"
                        />
                        <button
                            v-if="form.lideres.length > 1"
                            type="button"
                            class="grid size-[38px] shrink-0 place-items-center rounded-[10px] border border-border text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                            @click="removerLider(indice)"
                        >
                            &times;
                        </button>
                    </div>
                </div>

                <p class="mt-1.5 text-[11.5px] text-muted-foreground">
                    Escolha o membro cadastrado sempre que possível — assim o
                    nome acompanha o cadastro. O campo livre fica para quem
                    ainda não tem ficha.
                </p>
            </div>

            <label class="flex cursor-pointer items-center gap-2.5 text-sm">
                <input
                    v-model="form.ativo"
                    type="checkbox"
                    class="size-4 rounded border-border accent-[var(--primary)]"
                />
                Departamento ativo
            </label>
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
                {{ form.processing ? 'Criando...' : 'Criar departamento' }}
            </button>
        </template>
    </Modal>
</template>
