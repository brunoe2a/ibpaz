<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    FileSpreadsheet,
    FileText,
    HandCoins,
    Plus,
    Undo2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import InputError from '@/components/InputError.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import {
    SearchableSelect,
    SimpleSelect,
} from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import * as contribuicoesRoutes from '@/routes/financeiro/contribuicoes';

type Linha = {
    id: number;
    data: string;
    pessoa: string;
    membro_id: number | null;
    tipo: string | null;
    forma: string;
    valor: string;
    pode_estornar: boolean;
};

type Opcao = { value: string; label: string };

const props = defineProps<{
    contribuicoes: {
        data: Linha[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        inicio: string;
        fim: string;
        tipo_id: string;
        membro_id: string;
    };
    total: number;
    tipos: Opcao[];
    formas: Opcao[];
    membros: Opcao[];
    contas: (Opcao & { congregacao_id: number })[];
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Contribuições', href: '/financeiro/contribuicoes' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { confirmAction, toastError } = useSwal();

const { filtros, carregando } = useFiltrosListagem(
    contribuicoesRoutes.index.url(),
    { ...props.filtros },
    { only: ['contribuicoes', 'filtros', 'total'] },
);

const urlExcel = computed(() =>
    contribuicoesRoutes.exportar.url({ query: { ...filtros } }),
);

const modal = ref(false);
const form = useForm({
    congregacao_id: props.congregacao_padrao,
    conta_id: null as string | null,
    membro_id: null as string | null,
    tipo_id: null as string | null,
    forma: 'pix' as string | null,
    valor: 0,
    data_contribuicao: new Date().toLocaleDateString('en-CA') as string | null,
});

const contasDoForm = computed(() =>
    props.contas.filter((c) => c.congregacao_id === form.congregacao_id),
);

function salvar(): void {
    form.post(contribuicoesRoutes.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

async function estornar(linha: Linha): Promise<void> {
    const seguir = await confirmAction(
        'Estornar esta contribuição?',
        'O valor sai do financeiro por um lançamento contrário.',
        'Estornar',
    );

    if (seguir) {
        router.post(
            contribuicoesRoutes.estornar.url(linha.id),
            {},
            {
                preserveScroll: true,
                onError: (erros) => toastError(Object.values(erros)[0]),
            },
        );
    }
}
</script>

<template>
    <Head title="Contribuições" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Contri"
            title-accent="buições"
            description="Dado sigiloso: cada consulta por pessoa fica registrada."
        >
            <template #actions>
                <a
                    :href="urlExcel"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                >
                    <FileSpreadsheet class="size-4" />
                    Excel
                </a>
                <button
                    v-if="pode('contribuicoes.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Nova contribuição
                </button>
            </template>
        </PageHero>

        <StatCard
            :icon="HandCoins"
            label="Total no filtro"
            :value="formatarMoeda(total)"
            tone="primary"
        />

        <section class="adm-card grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="field-label">De</label>
                <input
                    v-model="filtros.inicio"
                    type="date"
                    class="field-input"
                />
            </div>
            <div>
                <label class="field-label">Até</label>
                <input v-model="filtros.fim" type="date" class="field-input" />
            </div>
            <div>
                <label class="field-label">Tipo</label>
                <SimpleSelect
                    :model-value="filtros.tipo_id"
                    :options="tipos"
                    allow-empty
                    empty-label="Todos"
                    placeholder="Todos"
                    @update:model-value="filtros.tipo_id = $event ?? ''"
                />
            </div>
            <div>
                <label class="field-label">Pessoa</label>
                <SearchableSelect
                    :model-value="filtros.membro_id"
                    :options="membros"
                    allow-empty
                    empty-label="Todas"
                    placeholder="Todas"
                    @update:model-value="filtros.membro_id = $event ?? ''"
                />
            </div>
        </section>

        <section
            class="adm-card overflow-hidden"
            :class="{ 'opacity-60': carregando }"
        >
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Pessoa</th>
                            <th>Tipo</th>
                            <th>Forma</th>
                            <th class="text-right">Valor</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="linha in contribuicoes.data" :key="linha.id">
                            <td>{{ formatarData(linha.data) }}</td>
                            <td>{{ linha.pessoa }}</td>
                            <td>{{ linha.tipo }}</td>
                            <td>{{ linha.forma }}</td>
                            <td class="text-right font-medium tabular-nums">
                                {{ formatarMoeda(linha.valor) }}
                            </td>
                            <td>
                                <MenuDeAcoes>
                                    <ItemDeAcao
                                        :icone="FileText"
                                        externo
                                        rotulo="Recibo em PDF"
                                        :href="
                                            contribuicoesRoutes.recibo.url(
                                                linha.id,
                                            )
                                        "
                                    />
                                    <ItemDeAcao
                                        v-if="linha.membro_id"
                                        :icone="FileText"
                                        externo
                                        rotulo="Informe do ano passado"
                                        :href="
                                            contribuicoesRoutes.informe.url(
                                                linha.membro_id,
                                            )
                                        "
                                    />
                                    <ItemDeAcao
                                        v-if="
                                            linha.pode_estornar &&
                                            pode('contribuicoes.editar')
                                        "
                                        :icone="Undo2"
                                        rotulo="Estornar"
                                        @selecionar="estornar(linha)"
                                    />
                                </MenuDeAcoes>
                            </td>
                        </tr>
                        <tr v-if="contribuicoes.data.length === 0">
                            <td
                                colspan="6"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma contribuição neste filtro.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Paginacao
                :links="contribuicoes.links"
                :de="contribuicoes.from"
                :ate="contribuicoes.to"
                :total="contribuicoes.total"
            />
        </section>
    </div>

    <Modal :open="modal" title="Nova contribuição" @close="modal = false">
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div v-if="veTodasCongregacoes">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                />
            </div>
            <CampoSelect
                v-model="form.membro_id"
                label="Pessoa"
                :opcoes="membros"
                rotulo-vazio="Anônima"
                :error="form.errors.membro_id"
            />
            <CampoSelect
                v-model="form.tipo_id"
                label="Tipo"
                :opcoes="tipos"
                :error="form.errors.tipo_id"
            />
            <CampoSelect
                v-model="form.conta_id"
                label="Conta"
                :opcoes="contasDoForm"
                :error="form.errors.conta_id"
            />
            <CampoSelect
                v-model="form.forma"
                label="Forma"
                :opcoes="formas"
                :rotulo-vazio="null"
            />
            <div>
                <label class="field-label">Valor</label>
                <MoneyInput v-model="form.valor" :error="!!form.errors.valor" />
                <InputError :message="form.errors.valor" />
            </div>
            <CampoData
                v-model="form.data_contribuicao"
                label="Data"
                :error="form.errors.data_contribuicao"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Registrar
            </button>
        </form>
    </Modal>
</template>
