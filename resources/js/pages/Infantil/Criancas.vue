<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import infantil from '@/routes/infantil';

const props = defineProps<{
    criancas: {
        data: {
            id: number;
            nome: string;
            data_nascimento: string | null;
            consentimento: boolean;
            responsaveis: number;
        }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { filtro: string; busca: string };
    pendentes: number;
    membros: { value: string; label: string }[];
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Infantil', href: '/infantil' },
            { title: 'Crianças', href: '/infantil/criancas' },
        ],
    },
});

const { veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const { filtros, carregando } = useFiltrosListagem(
    infantil.criancas.index.url(),
    { ...props.filtros },
    { only: ['criancas', 'filtros', 'pendentes'] },
);

const modal = ref(false);
const form = useForm({
    congregacao_id: props.congregacao_padrao,
    nome: '',
    data_nascimento: null as string | null,
    responsavel_nome: '',
    responsavel_telefone: '',
    parentesco: '',
});

function salvar(): void {
    form.post(infantil.criancas.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

const membroDosFilhos = ref<string | null>(null);

function trazer(): void {
    if (membroDosFilhos.value) {
        router.post(
            infantil.criancas.trazer.url(),
            { membro_id: membroDosFilhos.value },
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head title="Crianças" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Crian"
            title-accent="ças"
            description="Sem link público: o cadastro nasce aqui ou no portal do responsável."
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Cadastro mínimo
                </button>
            </template>
        </PageHero>

        <section class="adm-card flex flex-wrap items-end gap-3 p-4">
            <input
                v-model="filtros.busca"
                type="search"
                placeholder="Buscar criança..."
                class="field-input max-w-xs"
            />
            <button
                type="button"
                class="rounded-[10px] px-3 py-2 text-[13px] font-medium"
                :class="
                    filtros.filtro === 'pendentes'
                        ? 'bg-primary text-primary-foreground'
                        : 'border border-border text-muted-foreground'
                "
                @click="
                    filtros.filtro =
                        filtros.filtro === 'pendentes' ? '' : 'pendentes'
                "
            >
                Sem consentimento ({{ pendentes }})
            </button>
            <div class="ml-auto flex items-end gap-2">
                <div class="w-64">
                    <CampoSelect
                        v-model="membroDosFilhos"
                        label="Trazer filhos da ficha de"
                        :opcoes="membros"
                    />
                </div>
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2.5 text-sm font-medium"
                    @click="trazer"
                >
                    Trazer
                </button>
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
                            <th>Criança</th>
                            <th>Nascimento</th>
                            <th>Responsáveis</th>
                            <th>Consentimento</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="crianca in criancas.data" :key="crianca.id">
                            <td>
                                <Link
                                    :href="
                                        infantil.criancas.show.url(crianca.id)
                                    "
                                    class="font-medium hover:text-primary"
                                >
                                    {{ crianca.nome }}
                                </Link>
                            </td>
                            <td>{{ formatarData(crianca.data_nascimento) }}</td>
                            <td>{{ crianca.responsaveis }}</td>
                            <td>
                                <StatusTag
                                    :tone="
                                        crianca.consentimento
                                            ? 'success'
                                            : 'warning'
                                    "
                                >
                                    {{
                                        crianca.consentimento
                                            ? 'Autorizado'
                                            : 'Pendente'
                                    }}
                                </StatusTag>
                            </td>
                        </tr>
                        <tr v-if="criancas.data.length === 0">
                            <td
                                colspan="4"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma criança por aqui.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Paginacao
                :links="criancas.links"
                :de="criancas.from"
                :ate="criancas.to"
                :total="criancas.total"
            />
        </section>
    </div>

    <Modal :open="modal" title="Cadastro mínimo" @close="modal = false">
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div v-if="veTodasCongregacoes">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                />
            </div>
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoData
                v-model="form.data_nascimento"
                label="Nascimento"
                :error="form.errors.data_nascimento"
            />
            <CampoTexto
                v-model="form.responsavel_nome"
                label="Responsável"
                :error="form.errors.responsavel_nome"
            />
            <CampoTexto
                v-model="form.responsavel_telefone"
                label="Telefone"
                :error="form.errors.responsavel_telefone"
            />
            <CampoTexto v-model="form.parentesco" label="Parentesco" />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Cadastrar
            </button>
        </form>
    </Modal>
</template>
