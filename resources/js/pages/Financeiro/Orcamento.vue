<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CheckCheck, Copy, Save } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarMoeda } from '@/lib/mascaras';
import * as orcamentoRoutes from '@/routes/financeiro/orcamento';

type Plano = { id: number; codigo: string; nome: string; tipo: string };

type LinhaComparativo = {
    nome: string;
    previsto_mes: number;
    realizado_mes: number;
    previsto_acumulado: number;
    realizado_acumulado: number;
    variacao: number;
    percentual: number | null;
};

const props = defineProps<{
    filtros: {
        congregacao_id: number;
        ano: number;
        mes: number;
        departamento_id: string;
    };
    orcamento: { id: number; status: string } | null;
    planos: Plano[];
    grade: { plano_conta_id: number; mes: number; valor: number }[];
    comparativo: {
        planos: LinhaComparativo[];
        departamentos: LinhaComparativo[];
    };
    departamentos: { value: string; label: string }[];
    congregacoes: OpcaoCongregacao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Orçamento', href: '/financeiro/orcamento' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const MESES = [
    'Jan',
    'Fev',
    'Mar',
    'Abr',
    'Mai',
    'Jun',
    'Jul',
    'Ago',
    'Set',
    'Out',
    'Nov',
    'Dez',
];

const valores = reactive<Record<string, number>>({});

function carregarGrade(): void {
    for (const chave of Object.keys(valores)) {
        delete valores[chave];
    }

    for (const item of props.grade) {
        valores[`${item.plano_conta_id}|${item.mes}`] = item.valor;
    }
}

carregarGrade();
watch(() => props.grade, carregarGrade);

function totalDoPlano(id: number): number {
    return (
        MESES.reduce(
            (soma, _, i) =>
                soma + Math.round((valores[`${id}|${i + 1}`] ?? 0) * 100),
            0,
        ) / 100
    );
}

function repetir(id: number): void {
    const janeiro = valores[`${id}|1`] ?? 0;

    MESES.forEach((_, i) => {
        valores[`${id}|${i + 1}`] = janeiro;
    });
}

function subtotal(tipo: string): number {
    return props.planos
        .filter((p) => p.tipo === tipo)
        .reduce((soma, p) => soma + totalDoPlano(p.id), 0);
}

const secoes = computed(() => [
    { tipo: 'receita', titulo: 'Receitas' },
    { tipo: 'despesa', titulo: 'Despesas' },
]);

function navegar(mudanca: Record<string, string | number | null>): void {
    router.get(
        orcamentoRoutes.index.url(),
        { ...props.filtros, ...mudanca },
        { preserveScroll: true },
    );
}

const chave = computed(() => ({
    congregacao_id: props.filtros.congregacao_id,
    ano: props.filtros.ano,
}));

const salvando = useForm({});

function salvar(): void {
    salvando
        .transform(() => ({
            ...chave.value,
            departamento_id: props.filtros.departamento_id || null,
            itens: Object.entries(valores)
                .filter(([, valor]) => valor > 0)
                .map(([k, valor]) => {
                    const [plano_conta_id, mes] = k.split('|').map(Number);

                    return { plano_conta_id, mes, valor };
                }),
        }))
        .put(orcamentoRoutes.guardar.url(), {
            preserveScroll: true,
            onError: () => toastError('Confira os valores informados.'),
        });
}

const percentual = ref(0);

function copiar(): void {
    router.post(
        orcamentoRoutes.copiar.url(),
        { ...chave.value, percentual: percentual.value },
        { preserveScroll: true },
    );
}

function aprovar(): void {
    router.post(orcamentoRoutes.aprovar.url(), chave.value, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Orçamento" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Orça"
            title-accent="mento"
            description="O previsto para o ano, mês a mês, e como ele está indo."
        >
            <template #actions>
                <StatusTag
                    :tone="
                        orcamento?.status === 'aprovado' ? 'success' : 'warning'
                    "
                >
                    {{
                        orcamento?.status === 'aprovado'
                            ? 'Aprovado'
                            : 'Rascunho'
                    }}
                </StatusTag>
                <button
                    v-if="
                        orcamento &&
                        orcamento.status !== 'aprovado' &&
                        pode('financeiro.aprovar')
                    "
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                    @click="aprovar"
                >
                    <CheckCheck class="size-4" />
                    Aprovar
                </button>
                <button
                    v-if="pode('financeiro.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    :disabled="salvando.processing"
                    @click="salvar"
                >
                    <Save class="size-4" />
                    Salvar
                </button>
            </template>
        </PageHero>

        <section class="adm-card flex flex-wrap items-end gap-3 p-4">
            <div v-if="veTodasCongregacoes" class="w-56">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    :model-value="filtros.congregacao_id"
                    :congregacoes="congregacoes"
                    @update:model-value="navegar({ congregacao_id: $event })"
                />
            </div>
            <div class="w-28">
                <label class="field-label">Ano</label>
                <input
                    :value="filtros.ano"
                    type="number"
                    class="field-input"
                    @change="
                        navegar({
                            ano: Number(
                                ($event.target as HTMLInputElement).value,
                            ),
                        })
                    "
                />
            </div>
            <div class="w-56">
                <label class="field-label">Departamento</label>
                <SimpleSelect
                    :model-value="filtros.departamento_id"
                    :options="departamentos"
                    allow-empty
                    empty-label="Igreja toda"
                    placeholder="Igreja toda"
                    @update:model-value="
                        navegar({ departamento_id: $event ?? '' })
                    "
                />
            </div>
            <div v-if="pode('financeiro.editar')" class="flex items-end gap-2">
                <div class="w-28">
                    <label class="field-label">Reajuste %</label>
                    <input
                        v-model.number="percentual"
                        type="number"
                        class="field-input"
                    />
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2.5 text-sm font-medium"
                    @click="copiar"
                >
                    <Copy class="size-4" />
                    Copiar do ano anterior
                </button>
            </div>
        </section>

        <section
            v-for="secao in secoes"
            :key="secao.tipo"
            class="adm-card overflow-hidden"
        >
            <div class="flex justify-between gap-3 p-4">
                <h2 class="adm-title text-sm">{{ secao.titulo }}</h2>
                <span class="font-medium tabular-nums">
                    {{ formatarMoeda(subtotal(secao.tipo)) }}
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th class="min-w-48">Conta</th>
                            <th v-for="mes in MESES" :key="mes">{{ mes }}</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="plano in planos.filter(
                                (p) => p.tipo === secao.tipo,
                            )"
                            :key="plano.id"
                        >
                            <td>
                                {{ plano.nome }}
                                <button
                                    v-if="pode('financeiro.editar')"
                                    type="button"
                                    class="block text-xs text-primary"
                                    @click="repetir(plano.id)"
                                >
                                    Repetir janeiro no ano
                                </button>
                            </td>
                            <td
                                v-for="(mes, i) in MESES"
                                :key="mes"
                                class="min-w-32"
                            >
                                <MoneyInput
                                    :model-value="
                                        valores[`${plano.id}|${i + 1}`]
                                    "
                                    @update:model-value="
                                        valores[`${plano.id}|${i + 1}`] = $event
                                    "
                                />
                            </td>
                            <td class="text-right font-medium tabular-nums">
                                {{ formatarMoeda(totalDoPlano(plano.id)) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="adm-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <h2 class="adm-title text-sm">Previsto contra realizado</h2>
                <div class="w-32">
                    <SimpleSelect
                        :model-value="String(filtros.mes)"
                        :options="
                            MESES.map((label, i) => ({
                                value: String(i + 1),
                                label,
                            }))
                        "
                        :searchable="false"
                        @update:model-value="navegar({ mes: Number($event) })"
                    />
                </div>
            </div>
            <div
                v-for="bloco in [
                    { titulo: 'Por conta', linhas: comparativo.planos },
                    {
                        titulo: 'Por departamento',
                        linhas: comparativo.departamentos,
                    },
                ]"
                :key="bloco.titulo"
                class="overflow-x-auto"
            >
                <table v-if="bloco.linhas.length > 0" class="adm-table">
                    <thead>
                        <tr>
                            <th>{{ bloco.titulo }}</th>
                            <th class="text-right">Previsto no mês</th>
                            <th class="text-right">Realizado no mês</th>
                            <th class="text-right">Previsto acumulado</th>
                            <th class="text-right">Realizado acumulado</th>
                            <th class="text-right">Variação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="linha in bloco.linhas" :key="linha.nome">
                            <td>{{ linha.nome }}</td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.previsto_mes) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.realizado_mes) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.previsto_acumulado) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.realizado_acumulado) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.variacao) }}
                                <span
                                    v-if="linha.percentual !== null"
                                    class="text-xs text-muted-foreground"
                                >
                                    ({{ linha.percentual }}%)
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
