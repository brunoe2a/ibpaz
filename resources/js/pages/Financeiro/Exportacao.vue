<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import PageHero from '@/components/PageHero.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import * as exportacaoRoutes from '@/routes/financeiro/exportacao';

const props = defineProps<{
    filtros: { congregacao_id: number | null; inicio: string; fim: string };
    pendencias: string[];
    congregacoes: OpcaoCongregacao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Exportação contábil', href: '/financeiro/exportacao' },
        ],
    },
});

const { veTodasCongregacoes } = usePermissoes();

const formato = reactive({ separador: ';', data: 'd/m/Y', decimal: ',' });

function navegar(mudanca: Partial<typeof props.filtros>): void {
    router.get(
        exportacaoRoutes.index.url(),
        { ...props.filtros, ...mudanca },
        { preserveScroll: true },
    );
}

const urlCsv = computed(() =>
    exportacaoRoutes.csv.url({
        query: {
            ...(props.filtros.congregacao_id
                ? { congregacao_id: props.filtros.congregacao_id }
                : {}),
            inicio: props.filtros.inicio,
            fim: props.filtros.fim,
            ...formato,
        },
    }),
);
</script>

<template>
    <Head title="Exportação contábil" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Exportação "
            title-accent="contábil"
            description="CSV para o contador. Contribuição sai somada por tipo e dia, sem nome."
        />

        <section class="adm-card grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-3">
            <div v-if="veTodasCongregacoes">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    :model-value="filtros.congregacao_id"
                    :congregacoes="congregacoes"
                    @update:model-value="navegar({ congregacao_id: $event })"
                />
            </div>
            <div>
                <label class="field-label">De</label>
                <input
                    :value="filtros.inicio"
                    type="date"
                    class="field-input"
                    @change="
                        navegar({
                            inicio: ($event.target as HTMLInputElement).value,
                        })
                    "
                />
            </div>
            <div>
                <label class="field-label">Até</label>
                <input
                    :value="filtros.fim"
                    type="date"
                    class="field-input"
                    @change="
                        navegar({
                            fim: ($event.target as HTMLInputElement).value,
                        })
                    "
                />
            </div>
            <div>
                <label class="field-label">Separador</label>
                <SimpleSelect
                    v-model="formato.separador"
                    :options="[
                        { value: ';', label: 'Ponto e vírgula' },
                        { value: ',', label: 'Vírgula' },
                        { value: '|', label: 'Barra' },
                    ]"
                />
            </div>
            <div>
                <label class="field-label">Data</label>
                <SimpleSelect
                    v-model="formato.data"
                    :options="[
                        { value: 'd/m/Y', label: '31/12/2026' },
                        { value: 'Y-m-d', label: '2026-12-31' },
                    ]"
                />
            </div>
            <div>
                <label class="field-label">Decimal</label>
                <SimpleSelect
                    v-model="formato.decimal"
                    :options="[
                        { value: ',', label: 'Vírgula' },
                        { value: '.', label: 'Ponto' },
                    ]"
                />
            </div>
        </section>

        <section class="adm-card flex flex-col gap-3 p-5">
            <template v-if="pendencias.length > 0">
                <h2 class="adm-title text-sm">Falta o código contábil de:</h2>
                <ul class="list-disc pl-5 text-sm">
                    <li v-for="item in pendencias" :key="item">{{ item }}</li>
                </ul>
                <p class="text-[13px] text-muted-foreground">
                    Preencha em Contas e em Plano de contas, depois volte aqui.
                </p>
            </template>
            <a
                v-else
                :href="urlCsv"
                class="self-start rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
            >
                Baixar CSV
            </a>
        </section>
    </div>
</template>
