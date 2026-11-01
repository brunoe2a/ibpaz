<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Archive,
    Boxes,
    PackagePlus,
    Plus,
    ShieldCheck,
    Tag,
} from 'lucide-vue-next';
import { ref, watch } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import patrimonio from '@/routes/patrimonio';

type Opcao = { value: string; label: string };

const props = defineProps<{
    bens: {
        data: {
            id: number;
            plaqueta: string;
            nome: string;
            setor: string | null;
            categoria: string | null;
            status: string;
            status_rotulo: string;
            valor: string | null;
        }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        busca: string;
        setor_id: string;
        categoria_id: string;
        status: string;
        congregacao_id: string;
    };
    indicadores: {
        ativos: number;
        valor_total: string | null;
        aguardando: number | null;
        garantias: number;
    };
    pendencias: {
        id: number;
        plaqueta: string;
        nome: string;
        previsao: string;
    }[];
    ver_valor: boolean;
    opcoes: {
        categorias: Opcao[];
        setores: (Opcao & { congregacao_id: number })[];
        congregacoes: Opcao[];
        status: Opcao[];
        formas: Opcao[];
        congregacao_padrao: number | null;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Patrimônio', href: '/patrimonio' }] },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();
const { filtros } = useFiltrosListagem(
    patrimonio.index.url(),
    { ...props.filtros },
    { only: ['bens', 'filtros'] },
);

const modal = ref(false);
const form = useForm({
    congregacao_id: props.opcoes.congregacao_padrao?.toString() ?? null,
    categoria_id: null as string | null,
    nome: '',
    setor_id: null as string | null,
    forma_aquisicao: 'compra' as string | null,
    doador: '',
    valor_aquisicao: 0,
    data_aquisicao: null as string | null,
});

watch(
    () => form.congregacao_id,
    () => {
        form.setor_id = null;
    },
);

function setoresDoFormulario(): Opcao[] {
    return props.opcoes.setores.filter(
        (setor) => String(setor.congregacao_id) === form.congregacao_id,
    );
}

function salvar(): void {
    form.post(patrimonio.store.url(), {
        onError: () => toastError('Confira os campos destacados.'),
    });
}

const tons = {
    ativo: 'success',
    emprestado: 'info',
    em_manutencao: 'warning',
    baixado: 'neutral',
} as const;

function tom(status: string): 'success' | 'info' | 'warning' | 'neutral' {
    return tons[status as keyof typeof tons] ?? 'neutral';
}
</script>

<template>
    <Head title="Patrimônio" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Patrimônio"
            eyebrow="Bens da igreja"
            description="Plaquetas, movimentos e inventário."
        >
            <template #actions>
                <a
                    v-if="pode('patrimonio.editar') && filtros.setor_id"
                    :href="
                        patrimonio.etiquetas.url({
                            query: { setor_id: filtros.setor_id },
                        })
                    "
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                >
                    <Tag class="size-4" />
                    Etiquetas do setor
                </a>
                <Link
                    v-if="pode('patrimonio.editar')"
                    :href="patrimonio.inventarios.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                >
                    <Archive class="size-4" />
                    Inventários
                </Link>
                <button
                    v-if="pode('patrimonio.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Novo bem
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                label="Bens em uso"
                :value="String(indicadores.ativos)"
                :icon="Boxes"
            />
            <StatCard
                v-if="indicadores.valor_total !== null"
                label="Valor total"
                :value="formatarMoeda(indicadores.valor_total)"
                :icon="ShieldCheck"
                tone="success"
            />
            <Link
                v-if="indicadores.aguardando !== null"
                :href="patrimonio.tombamento.url()"
            >
                <StatCard
                    label="Aguardando tombamento"
                    :value="String(indicadores.aguardando)"
                    :icon="PackagePlus"
                    tone="warning"
                />
            </Link>
            <StatCard
                label="Garantias em 30 dias"
                :value="String(indicadores.garantias)"
                :icon="AlertTriangle"
                tone="info"
            />
        </div>

        <section
            v-if="pendencias.length > 0"
            class="adm-card flex flex-col gap-2 p-5 text-sm"
        >
            <p class="adm-eyebrow">Pendências: empréstimos atrasados</p>
            <Link
                v-for="item in pendencias"
                :key="item.id"
                :href="patrimonio.show.url(item.id)"
                class="text-primary"
            >
                {{ item.plaqueta }}, {{ item.nome }}: devia voltar em
                {{ formatarData(item.previsao) }}
            </Link>
        </section>

        <div class="adm-card flex flex-col gap-3 p-4 xl:flex-row">
            <input
                v-model="filtros.busca"
                type="search"
                placeholder="Nome ou plaqueta"
                class="field-input xl:flex-1"
            />
            <div class="xl:w-48">
                <SimpleSelect
                    v-model="filtros.setor_id"
                    :options="opcoes.setores"
                    allow-empty
                    empty-label="Todos os setores"
                    placeholder="Todos os setores"
                />
            </div>
            <div class="xl:w-48">
                <SimpleSelect
                    v-model="filtros.categoria_id"
                    :options="opcoes.categorias"
                    allow-empty
                    empty-label="Todas as categorias"
                    placeholder="Todas as categorias"
                />
            </div>
            <div class="xl:w-44">
                <SimpleSelect
                    v-model="filtros.status"
                    :options="opcoes.status"
                    allow-empty
                    empty-label="Em uso"
                    placeholder="Em uso"
                />
            </div>
            <div v-if="opcoes.congregacoes.length > 1" class="xl:w-44">
                <SimpleSelect
                    v-model="filtros.congregacao_id"
                    :options="opcoes.congregacoes"
                    allow-empty
                    empty-label="Todas"
                    placeholder="Todas"
                />
            </div>
        </div>

        <div class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Plaqueta</th>
                        <th>Bem</th>
                        <th>Setor</th>
                        <th>Categoria</th>
                        <th v-if="ver_valor">Valor</th>
                        <th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="bem in bens.data" :key="bem.id">
                        <td class="font-mono text-xs">{{ bem.plaqueta }}</td>
                        <td>
                            <Link
                                :href="patrimonio.show.url(bem.id)"
                                class="font-medium text-primary"
                            >
                                {{ bem.nome }}
                            </Link>
                        </td>
                        <td>{{ bem.setor ?? '—' }}</td>
                        <td>{{ bem.categoria }}</td>
                        <td v-if="ver_valor">{{ formatarMoeda(bem.valor) }}</td>
                        <td>
                            <StatusTag :tone="tom(bem.status)">
                                {{ bem.status_rotulo }}
                            </StatusTag>
                        </td>
                    </tr>
                    <tr v-if="bens.data.length === 0">
                        <td colspan="6" class="text-muted-foreground">
                            Nenhum bem encontrado.
                        </td>
                    </tr>
                </tbody>
            </table>
            <Paginacao
                :links="bens.links"
                :de="bens.from"
                :ate="bens.to"
                :total="bens.total"
            />
        </div>
    </div>

    <Modal
        :open="modal"
        title="Novo bem"
        max-width="2xl"
        @close="modal = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoSelect
                    v-if="opcoes.congregacoes.length > 1"
                    v-model="form.congregacao_id"
                    label="Congregação"
                    :opcoes="opcoes.congregacoes"
                    :rotulo-vazio="null"
                    :error="form.errors.congregacao_id"
                />
                <CampoSelect
                    v-model="form.categoria_id"
                    label="Categoria"
                    :opcoes="opcoes.categorias"
                    rotulo-vazio="Escolha"
                    :error="form.errors.categoria_id"
                />
                <CampoSelect
                    v-model="form.setor_id"
                    label="Setor"
                    :opcoes="setoresDoFormulario()"
                    rotulo-vazio="Sem setor"
                    :error="form.errors.setor_id"
                />
                <CampoSelect
                    v-model="form.forma_aquisicao"
                    label="Como chegou"
                    :opcoes="opcoes.formas"
                    :rotulo-vazio="null"
                />
                <CampoTexto
                    v-if="form.forma_aquisicao === 'doacao'"
                    v-model="form.doador"
                    label="Doador"
                    :error="form.errors.doador"
                />
                <div>
                    <label class="field-label">Valor</label>
                    <MoneyInput v-model="form.valor_aquisicao" />
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                Compra paga pela tesouraria não entra aqui: ela aparece em
                Aguardando tombamento.
            </p>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>
</template>
