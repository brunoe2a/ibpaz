<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Upload } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import * as conciliacaoRoutes from '@/routes/financeiro/conciliacao';

type Linha = {
    id: number;
    data: string;
    descricao: string;
    valor: number;
    status: string;
    motivo_ignorado: string | null;
    lancamento: { id: number; descricao: string; valor: string } | null;
    candidatos: { id: number; descricao: string; data: string | null }[];
};

const props = defineProps<{
    contas: { value: string; label: string }[];
    filtros: { conta_id: string; status: string };
    resumo: {
        pendentes: number;
        conciliadas: number;
        ignoradas: number;
    } | null;
    linhas: {
        data: Linha[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    } | null;
    planos: { value: string; label: string; tipo: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Conciliação', href: '/financeiro/conciliacao' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

function navegar(mudanca: Partial<typeof props.filtros>): void {
    router.get(
        conciliacaoRoutes.index.url(),
        { ...props.filtros, ...mudanca },
        { preserveScroll: true },
    );
}

function comErro(erros: Record<string, string>): void {
    toastError(Object.values(erros)[0]);
}

function importar(evento: Event): void {
    const entrada = evento.target as HTMLInputElement;
    const arquivo = entrada.files?.[0];

    if (arquivo) {
        router.post(
            conciliacaoRoutes.importar.url(),
            { conta_id: props.filtros.conta_id, arquivo },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: comErro,
                onFinish: () => {
                    entrada.value = '';
                },
            },
        );
    }
}

function conciliar(linha: Linha, lancamentoId: number): void {
    router.post(
        conciliacaoRoutes.conciliar.url(linha.id),
        { lancamento_id: lancamentoId },
        { preserveScroll: true, onError: comErro },
    );
}

function desfazer(linha: Linha): void {
    router.post(
        conciliacaoRoutes.desfazer.url(linha.id),
        {},
        { preserveScroll: true },
    );
}

const emLancamento = ref<Linha | null>(null);
const formLancar = useForm({ plano_conta_id: null as string | null });

const planosDaLinha = computed(() =>
    props.planos.filter(
        (plano) =>
            plano.tipo ===
            ((emLancamento.value?.valor ?? 0) < 0 ? 'despesa' : 'receita'),
    ),
);

function lancar(): void {
    if (emLancamento.value) {
        formLancar.post(conciliacaoRoutes.lancar.url(emLancamento.value.id), {
            preserveScroll: true,
            onError: comErro,
            onSuccess: () => {
                emLancamento.value = null;
                formLancar.reset();
            },
        });
    }
}

const emIgnorar = ref<Linha | null>(null);
const formIgnorar = useForm({ motivo: '' });

function ignorar(): void {
    if (emIgnorar.value) {
        formIgnorar.post(conciliacaoRoutes.ignorar.url(emIgnorar.value.id), {
            preserveScroll: true,
            onError: comErro,
            onSuccess: () => {
                emIgnorar.value = null;
                formIgnorar.reset();
            },
        });
    }
}
</script>

<template>
    <Head title="Conciliação" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Conci"
            title-accent="liação"
            description="O extrato do banco ao lado dos lançamentos. Quem confirma é você."
        >
            <template
                v-if="pode('financeiro.cadastrar') && filtros.conta_id"
                #actions
            >
                <label
                    class="inline-flex cursor-pointer items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    <Upload class="size-4" />
                    Importar OFX ou CSV
                    <input
                        type="file"
                        accept=".ofx,.csv,.txt"
                        class="sr-only"
                        @change="importar"
                    />
                </label>
            </template>
        </PageHero>

        <section class="adm-card flex flex-wrap items-end gap-3 p-4">
            <div class="w-64">
                <label class="field-label">Conta</label>
                <SimpleSelect
                    :model-value="filtros.conta_id"
                    :options="contas"
                    @update:model-value="navegar({ conta_id: $event ?? '' })"
                />
            </div>
            <div class="flex gap-1">
                <button
                    v-for="aba in [
                        {
                            valor: 'pendente',
                            rotulo: `Pendentes (${resumo?.pendentes ?? 0})`,
                        },
                        {
                            valor: 'conciliado',
                            rotulo: `Conciliadas (${resumo?.conciliadas ?? 0})`,
                        },
                        {
                            valor: 'ignorado',
                            rotulo: `Ignoradas (${resumo?.ignoradas ?? 0})`,
                        },
                    ]"
                    :key="aba.valor"
                    type="button"
                    class="rounded-[10px] px-3 py-2 text-[13px] font-medium"
                    :class="
                        filtros.status === aba.valor
                            ? 'bg-primary text-primary-foreground'
                            : 'border border-border text-muted-foreground'
                    "
                    @click="navegar({ status: aba.valor })"
                >
                    {{ aba.rotulo }}
                </button>
            </div>
        </section>

        <section v-if="linhas" class="adm-card overflow-hidden">
            <div
                class="grid gap-3 p-4 text-xs text-muted-foreground lg:grid-cols-2"
            >
                <p class="adm-eyebrow">Extrato</p>
                <p class="adm-eyebrow">Lançamentos</p>
            </div>
            <div
                v-for="linha in linhas.data"
                :key="linha.id"
                class="grid gap-3 border-t border-border p-4 lg:grid-cols-2"
            >
                <div class="text-sm">
                    <p class="font-medium">{{ linha.descricao }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ formatarData(linha.data) }}
                    </p>
                    <p
                        class="font-medium tabular-nums"
                        :class="
                            linha.valor < 0
                                ? 'text-destructive'
                                : 'text-success'
                        "
                    >
                        {{ formatarMoeda(linha.valor) }}
                    </p>
                </div>

                <div class="flex flex-col gap-2 text-sm">
                    <template v-if="linha.status === 'pendente'">
                        <button
                            v-for="candidato in linha.candidatos"
                            :key="candidato.id"
                            type="button"
                            class="rounded-[10px] border border-border px-3 py-2 text-left hover:bg-secondary"
                            :disabled="!pode('financeiro.editar')"
                            @click="conciliar(linha, candidato.id)"
                        >
                            Conciliar com {{ candidato.descricao }} ·
                            {{ formatarData(candidato.data) }}
                        </button>
                        <p
                            v-if="linha.candidatos.length === 0"
                            class="text-muted-foreground"
                        >
                            Sem sugestão de mesmo valor em 3 dias.
                        </p>
                        <div
                            v-if="pode('financeiro.editar')"
                            class="flex gap-3 text-[13px] font-medium"
                        >
                            <button
                                type="button"
                                class="text-primary"
                                @click="emLancamento = linha"
                            >
                                Criar lançamento
                            </button>
                            <button type="button" @click="emIgnorar = linha">
                                Ignorar
                            </button>
                        </div>
                    </template>
                    <template v-else>
                        <StatusTag
                            class="self-start"
                            :tone="
                                linha.status === 'conciliado'
                                    ? 'success'
                                    : 'neutral'
                            "
                        >
                            {{
                                linha.status === 'conciliado'
                                    ? 'Conciliada'
                                    : 'Ignorada'
                            }}
                        </StatusTag>
                        <p>
                            {{
                                linha.lancamento?.descricao ??
                                linha.motivo_ignorado
                            }}
                        </p>
                        <button
                            v-if="pode('financeiro.editar')"
                            type="button"
                            class="self-start text-[13px] font-medium"
                            @click="desfazer(linha)"
                        >
                            Desfazer
                        </button>
                    </template>
                </div>
            </div>
            <p
                v-if="linhas.data.length === 0"
                class="border-t border-border py-12 text-center text-[13px] text-muted-foreground"
            >
                Nada por aqui.
            </p>
            <Paginacao
                :links="linhas.links"
                :de="linhas.from"
                :ate="linhas.to"
                :total="linhas.total"
            />
        </section>
    </div>

    <Modal
        :open="emLancamento !== null"
        title="Criar lançamento"
        :eyebrow="emLancamento?.descricao"
        @close="emLancamento = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="lancar">
            <CampoSelect
                v-model="formLancar.plano_conta_id"
                label="Plano de contas"
                :opcoes="planosDaLinha"
                :error="formLancar.errors.plano_conta_id"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="formLancar.processing"
            >
                Lançar e conciliar
            </button>
        </form>
    </Modal>

    <Modal
        :open="emIgnorar !== null"
        title="Ignorar linha"
        :eyebrow="emIgnorar?.descricao"
        @close="emIgnorar = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="ignorar">
            <CampoTexto
                v-model="formIgnorar.motivo"
                label="Motivo"
                :error="formIgnorar.errors.motivo"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="formIgnorar.processing"
            >
                Ignorar
            </button>
        </form>
    </Modal>
</template>
