<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowDownCircle,
    ArrowUpCircle,
    Landmark,
    Scale,
} from 'lucide-vue-next';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import GraficoCard from '@/components/GraficoCard.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { formatarMoeda } from '@/lib/mascaras';
import financeiro from '@/routes/financeiro';

const props = defineProps<{
    filtros: { congregacao_id: string };
    mes: { receitas: number; despesas: number; resultado: number };
    saldo_total: number;
    contas: {
        id: number;
        nome: string;
        congregacao: string | null;
        saldo: string;
    }[];
    fundos: { id: number; nome: string; saldo: string }[];
    grafico: { rotulos: string[]; receitas: number[]; despesas: number[] };
    contribuicoes: { tipo: string; mes: number; ano: number }[];
    congregacoes: OpcaoCongregacao[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Financeiro', href: '/financeiro' }] },
});

const { veTodasCongregacoes } = usePermissoes();

const hoje = new Date();
hoje.setDate(0);

const competencia = ref(hoje.toLocaleDateString('en-CA').slice(0, 7));

function trocarCongregacao(valor: number | null): void {
    router.get(
        financeiro.index.url(),
        valor === null ? {} : { congregacao_id: valor },
        { preserveScroll: true },
    );
}

const congregacaoAtual = () =>
    props.filtros.congregacao_id === ''
        ? null
        : Number(props.filtros.congregacao_id);
</script>

<template>
    <Head title="Financeiro" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Financeiro da "
            title-accent="igreja"
            description="Saldos, entradas e saídas, calculados a partir dos lançamentos."
        >
            <template #actions>
                <Link
                    :href="financeiro.lancamentos.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Lançamentos
                </Link>
            </template>
        </PageHero>

        <div v-if="veTodasCongregacoes" class="max-w-xs">
            <CongregacaoSelect
                :model-value="congregacaoAtual()"
                :congregacoes="congregacoes"
                @update:model-value="trocarCongregacao"
            />
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Saldo total"
                :value="formatarMoeda(saldo_total)"
                :icon="Landmark"
                tone="primary"
            />
            <StatCard
                label="Receitas do mês"
                :value="formatarMoeda(mes.receitas)"
                :icon="ArrowDownCircle"
                tone="success"
            />
            <StatCard
                label="Despesas do mês"
                :value="formatarMoeda(mes.despesas)"
                :icon="ArrowUpCircle"
                tone="danger"
            />
            <StatCard
                label="Resultado do mês"
                :value="formatarMoeda(mes.resultado)"
                :icon="Scale"
                :tone="mes.resultado >= 0 ? 'success' : 'danger'"
            />
        </div>

        <GraficoCard
            titulo="Últimos 12 meses"
            tipo="barra"
            :rotulos="grafico.rotulos"
            :series="[
                { nome: 'Receitas', valores: grafico.receitas },
                { nome: 'Despesas', valores: grafico.despesas },
            ]"
            :formatar-valor="formatarMoeda"
        />

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="adm-card flex flex-col gap-3 p-5">
                <h2 class="adm-title text-sm">Saldo por conta</h2>
                <ul class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="conta in contas"
                        :key="conta.id"
                        class="flex justify-between gap-3"
                    >
                        <span>{{ conta.nome }}</span>
                        <span class="font-medium tabular-nums">
                            {{ formatarMoeda(conta.saldo) }}
                        </span>
                    </li>
                    <li
                        v-if="contas.length === 0"
                        class="text-muted-foreground"
                    >
                        Nenhuma conta cadastrada.
                    </li>
                </ul>
            </section>

            <section
                v-if="fundos.length > 0"
                class="adm-card flex flex-col gap-3 p-5"
            >
                <h2 class="adm-title text-sm">Saldo por fundo</h2>
                <ul class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="fundo in fundos"
                        :key="fundo.id"
                        class="flex justify-between gap-3"
                    >
                        <span>{{ fundo.nome }}</span>
                        <span class="font-medium tabular-nums">
                            {{ formatarMoeda(fundo.saldo) }}
                        </span>
                    </li>
                </ul>
            </section>

            <section class="adm-card flex flex-col gap-3 p-5">
                <h2 class="adm-title text-sm">Contribuições por tipo</h2>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-muted-foreground">
                            <th class="font-medium">Tipo</th>
                            <th class="text-right font-medium">No mês</th>
                            <th class="text-right font-medium">No ano</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="linha in contribuicoes" :key="linha.tipo">
                            <td class="py-1">{{ linha.tipo }}</td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.mes) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.ano) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>

        <section class="adm-card flex flex-wrap items-end gap-3 p-5">
            <div>
                <label class="field-label">Balancete do mês</label>
                <input v-model="competencia" type="month" class="field-input" />
            </div>
            <a
                :href="
                    financeiro.balancete.url({
                        query: {
                            competencia,
                            ...(filtros.congregacao_id
                                ? { congregacao_id: filtros.congregacao_id }
                                : {}),
                        },
                    })
                "
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
            >
                Baixar PDF
            </a>
        </section>
    </div>
</template>
