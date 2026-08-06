<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { vMaska } from 'maska/vue';
import {
    Building2,
    Church,
    MapPin,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import DatePicker from '@/components/DatePicker.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { OPCOES_DE_SITUACAO_FEMININA, paraOpcoes } from '@/lib/opcoes';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import {
    enderecoResumido,
    formatarCep,
    formatarTelefone,
    UNIDADES_FEDERATIVAS,
} from '@/lib/mascaras';
import * as congregacoesRoutes from '@/routes/congregacoes';

type Congregacao = {
    id: number;
    nome: string;
    tipo: string;
    tipo_rotulo: string;
    tipo_tom: string;
    endereco: string | null;
    bairro: string | null;
    cidade: string | null;
    estado: string | null;
    cep: string | null;
    telefone: string | null;
    email: string | null;
    pastor_responsavel: string | null;
    data_fundacao: string | null;
    ativa: boolean;
    usuarios_count: number;
    membros_count: number;
};

const props = defineProps<{
    congregacoes: {
        data: Congregacao[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { busca: string; tipo: string; status: string };
    tipos: { value: string; label: string }[];
    estatisticas: {
        total: number;
        filiais: number;
        ativas: number;
        tem_sede: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Congregações', href: '/congregacoes' }],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    congregacoesRoutes.index.url(),
    { ...props.filtros },
    { only: ['congregacoes', 'filtros', 'estatisticas'] },
);

const modalAberto = ref(false);
const emEdicao = ref<Congregacao | null>(null);

const form = useForm({
    nome: '',
    tipo: 'filial',
    endereco: '',
    bairro: '',
    cidade: '',
    estado: '',
    cep: '',
    telefone: '',
    email: '',
    pastor_responsavel: '',
    data_fundacao: '',
    ativa: true,
});

const tituloModal = computed(() =>
    emEdicao.value ? 'Editar congregação' : 'Nova congregação',
);

/**
 * Só faz sentido oferecer "Sede" quando ainda não existe uma — ou quando é a
 * própria sede sendo editada.
 */
const tiposDisponiveis = computed(() =>
    props.tipos.filter(
        (tipo) =>
            tipo.value !== 'sede' ||
            !props.estatisticas.tem_sede ||
            emEdicao.value?.tipo === 'sede',
    ),
);

function abrirNova(): void {
    emEdicao.value = null;
    form.reset();
    form.clearErrors();
    form.tipo = 'filial';
    modalAberto.value = true;
}

function abrirEdicao(congregacao: Congregacao): void {
    emEdicao.value = congregacao;
    form.clearErrors();
    form.nome = congregacao.nome;
    form.tipo = congregacao.tipo;
    form.endereco = congregacao.endereco ?? '';
    form.bairro = congregacao.bairro ?? '';
    form.cidade = congregacao.cidade ?? '';
    form.estado = congregacao.estado ?? '';
    form.cep = formatarCep(congregacao.cep);
    form.telefone = formatarTelefone(congregacao.telefone);
    form.email = congregacao.email ?? '';
    form.pastor_responsavel = congregacao.pastor_responsavel ?? '';
    form.data_fundacao = congregacao.data_fundacao ?? '';
    form.ativa = congregacao.ativa;
    modalAberto.value = true;
}

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onSuccess: () => {
            modalAberto.value = false;
            form.reset();
        },
        onError: () =>
            toastError('Confira os campos destacados e tente novamente.'),
    };

    if (emEdicao.value) {
        form.put(congregacoesRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(congregacoesRoutes.store.url(), opcoes);
    }
}

function excluir(congregacao: Congregacao): void {
    const temVinculos =
        congregacao.usuarios_count > 0 || congregacao.membros_count > 0;

    void confirmDelete(
        temVinculos
            ? `${congregacao.nome} tem registros vinculados e será inativada, não excluída.`
            : `A congregação ${congregacao.nome} será removida.`,
        congregacoesRoutes.destroy.url(congregacao.id),
        { preserveState: true },
    );
}

/** As UFs sao uma lista de strings; o select trabalha com { value, label }. */
const opcoesDeEstado = computed(() =>
    paraOpcoes(
        UNIDADES_FEDERATIVAS,
        (uf) => uf,
        (uf) => uf,
    ),
);
</script>

<template>
    <Head title="Congregações" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Sede e "
            title-accent="filiais"
            description="A espinha dorsal do sistema: todo membro, departamento, evento e chamado pertence a uma congregação. A IBPaz tem uma única sede."
        >
            <template #actions>
                <button
                    v-if="pode('congregacoes.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirNova"
                >
                    <Plus class="size-4" />
                    Nova congregação
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Congregações"
                :value="String(estatisticas.total)"
                :icon="Building2"
                tone="primary"
            />
            <StatCard
                label="Filiais"
                :value="String(estatisticas.filiais)"
                :icon="Church"
                tone="info"
            />
            <StatCard
                label="Ativas"
                :value="String(estatisticas.ativas)"
                :icon="MapPin"
                tone="success"
            />
            <StatCard
                label="Sede cadastrada"
                :value="estatisticas.tem_sede ? 'Sim' : 'Não'"
                :icon="Church"
                :tone="estatisticas.tem_sede ? 'purple' : 'warning'"
                :footer="
                    estatisticas.tem_sede
                        ? 'Congregação padrão dos formulários'
                        : 'Cadastre a sede antes das filiais'
                "
            />
        </div>

        <section class="adm-card overflow-hidden">
            <div
                class="flex flex-col gap-3 border-b border-[color:var(--border-soft)] p-4 lg:flex-row lg:items-center"
            >
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por nome, cidade ou pastor..."
                        class="field-input pl-9"
                    />
                </div>

                <div class="lg:w-44">
                    <SimpleSelect
                        v-model="filtros.tipo"
                        :options="[...tipos]"
                        allow-empty
                        empty-label="Sede e filiais"
                        placeholder="Sede e filiais"
                    />
                </div>

                <div class="lg:w-40">
                    <SimpleSelect
                        v-model="filtros.status"
                        :options="OPCOES_DE_SITUACAO_FEMININA"
                        allow-empty
                        empty-label="Todas"
                        placeholder="Todas"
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
                            <th>Congregação</th>
                            <th>Tipo</th>
                            <th>Localização</th>
                            <th>Pastor responsável</th>
                            <th>Membros</th>
                            <th>Status</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="congregacao in congregacoes.data"
                            :key="congregacao.id"
                        >
                            <td>
                                <div class="flex flex-col">
                                    <span class="font-medium">{{
                                        congregacao.nome
                                    }}</span>
                                    <span
                                        v-if="congregacao.telefone"
                                        class="text-[12px] text-muted-foreground"
                                    >
                                        {{
                                            formatarTelefone(
                                                congregacao.telefone,
                                            )
                                        }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                <StatusTag :tone="congregacao.tipo_tom">
                                    {{ congregacao.tipo_rotulo }}
                                </StatusTag>
                            </td>
                            <td class="max-w-[280px]">
                                <span
                                    class="line-clamp-1 text-muted-foreground"
                                >
                                    {{ enderecoResumido(congregacao) || '—' }}
                                </span>
                            </td>
                            <td>{{ congregacao.pastor_responsavel ?? '—' }}</td>
                            <td>
                                <span
                                    class="inline-flex items-center gap-1.5 text-muted-foreground"
                                >
                                    <Users class="size-3.5" />
                                    {{ congregacao.membros_count }}
                                </span>
                            </td>
                            <td>
                                <StatusTag
                                    :tone="
                                        congregacao.ativa ? 'success' : 'danger'
                                    "
                                >
                                    {{
                                        congregacao.ativa ? 'Ativa' : 'Inativa'
                                    }}
                                </StatusTag>
                            </td>
                            <td>
                                <div
                                    class="flex items-center justify-end gap-1"
                                >
                                    <button
                                        v-if="pode('congregacoes.editar')"
                                        type="button"
                                        title="Editar"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                                        @click="abrirEdicao(congregacao)"
                                    >
                                        <Pencil class="size-4" />
                                    </button>
                                    <button
                                        v-if="
                                            pode('congregacoes.deletar') &&
                                            congregacao.tipo !== 'sede'
                                        "
                                        type="button"
                                        title="Excluir ou inativar"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                                        @click="excluir(congregacao)"
                                    >
                                        <Trash2 class="size-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="congregacoes.data.length === 0">
                            <td colspan="7" class="py-14 text-center">
                                <Building2
                                    class="mx-auto mb-3 size-8 text-muted-foreground/40"
                                />
                                <p class="font-medium">
                                    Nenhuma congregação encontrada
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
                :links="congregacoes.links"
                :de="congregacoes.from"
                :ate="congregacoes.to"
                :total="congregacoes.total"
            />

            <div
                v-if="carregando"
                class="border-t border-[color:var(--border-soft)] px-4 py-2 text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
            >
                Carregando...
            </div>
        </section>
    </div>

    <Modal
        :open="modalAberto"
        :title="tituloModal"
        eyebrow="Sede e filiais"
        max-width="2xl"
        @close="modalAberto = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div class="grid gap-4 sm:grid-cols-[1fr_180px]">
                <div>
                    <label class="field-label" for="cong-nome">Nome</label>
                    <input
                        id="cong-nome"
                        v-model="form.nome"
                        type="text"
                        class="field-input mt-1"
                        placeholder="IBPaz Filial Jardim Europa"
                    />
                    <InputError :message="form.errors.nome" />
                </div>
                <div>
                    <label class="field-label" for="cong-tipo">Tipo</label>
                    <div id="cong-tipo" class="mt-1">
                        <SimpleSelect
                            v-model="form.tipo"
                            :options="[...tiposDisponiveis]"
                            placeholder="Selecione o tipo"
                        />
                    </div>
                    <InputError :message="form.errors.tipo" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-[1fr_160px]">
                <div>
                    <label class="field-label" for="cong-endereco">
                        Endereço
                    </label>
                    <input
                        id="cong-endereco"
                        v-model="form.endereco"
                        type="text"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.endereco" />
                </div>
                <div>
                    <label class="field-label" for="cong-cep">CEP</label>
                    <input
                        id="cong-cep"
                        v-model="form.cep"
                        v-maska="'#####-###'"
                        type="text"
                        class="field-input mt-1"
                        placeholder="78000-000"
                    />
                    <InputError :message="form.errors.cep" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="field-label" for="cong-bairro">Bairro</label>
                    <input
                        id="cong-bairro"
                        v-model="form.bairro"
                        type="text"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.bairro" />
                </div>
                <div>
                    <label class="field-label" for="cong-cidade">Cidade</label>
                    <input
                        id="cong-cidade"
                        v-model="form.cidade"
                        type="text"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.cidade" />
                </div>
                <div>
                    <label class="field-label" for="cong-estado">Estado</label>
                    <div id="cong-estado" class="mt-1">
                        <SimpleSelect
                            v-model="form.estado"
                            :options="opcoesDeEstado"
                            allow-empty
                            empty-label="—"
                            placeholder="—"
                        />
                    </div>
                    <InputError :message="form.errors.estado" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="cong-telefone">
                        Telefone
                    </label>
                    <input
                        id="cong-telefone"
                        v-model="form.telefone"
                        v-maska="{
                            mask: ['(##) ####-####', '(##) #####-####'],
                        }"
                        type="text"
                        class="field-input mt-1"
                        placeholder="(65) 99999-8888"
                    />
                    <InputError :message="form.errors.telefone" />
                </div>
                <div>
                    <label class="field-label" for="cong-email">E-mail</label>
                    <input
                        id="cong-email"
                        v-model="form.email"
                        type="email"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.email" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="cong-pastor">
                        Pastor responsável
                    </label>
                    <input
                        id="cong-pastor"
                        v-model="form.pastor_responsavel"
                        type="text"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.pastor_responsavel" />
                </div>
                <div>
                    <label class="field-label">Data de fundação</label>
                    <DatePicker v-model="form.data_fundacao" class="mt-1" />
                    <InputError :message="form.errors.data_fundacao" />
                </div>
            </div>

            <label class="flex cursor-pointer items-center gap-2.5 text-sm">
                <input
                    v-model="form.ativa"
                    type="checkbox"
                    class="size-4 rounded border-border accent-[var(--primary)]"
                />
                Congregação ativa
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
                {{ form.processing ? 'Salvando...' : 'Salvar' }}
            </button>
        </template>
    </Modal>
</template>
