<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowDownLeft,
    ArrowUpRight,
    FileText,
    Repeat,
    Search,
    UserPlus,
} from 'lucide-vue-next';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { formatarData } from '@/lib/mascaras';
import * as membrosRoutes from '@/routes/membros';
import * as transferenciasRoutes from '@/routes/transferencias';

type Entrada = {
    id: number;
    nome: string;
    igreja: string | null;
    cidade: string | null;
    estado: string | null;
    data: string | null;
    status_rotulo: string;
    status_tom: string;
};

type Saida = {
    id: number;
    membro_id: number;
    nome: string | null;
    igreja: string;
    cidade: string | null;
    estado: string | null;
    data: string;
    observacoes: string | null;
};

const props = defineProps<{
    entradas: Entrada[];
    saidas: Saida[];
    filtros: { busca: string; de: string; ate: string };
    estatisticas: {
        entradas_no_ano: number;
        saidas_no_ano: number;
        total_entradas: number;
        total_saidas: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Transferências', href: '/transferencias' }],
    },
});

const { pode } = usePermissoes();

const { filtros, carregando, limpar } = useFiltrosListagem(
    transferenciasRoutes.index.url(),
    { ...props.filtros },
    { only: ['entradas', 'saidas', 'filtros', 'estatisticas'] },
);

function local(item: { cidade: string | null; estado: string | null }): string {
    return [item.cidade, item.estado].filter(Boolean).join('/') || '—';
}
</script>

<template>
    <Head title="Transferências" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Entradas e saídas por "
            title-accent="transferência"
            description="Quem chegou de outra igreja e quem partiu daqui. A saída gera a carta de transferência em PDF."
        >
            <template #actions>
                <Link
                    v-if="pode('membros.cadastrar')"
                    :href="
                        membrosRoutes.create.url({
                            query: { forma_entrada: 'transferencia' },
                        })
                    "
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                >
                    <UserPlus class="size-4" />
                    Novo membro por transferência
                </Link>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Entradas no ano"
                :value="String(estatisticas.entradas_no_ano)"
                :icon="ArrowDownLeft"
                tone="success"
            />
            <StatCard
                label="Saídas no ano"
                :value="String(estatisticas.saidas_no_ano)"
                :icon="ArrowUpRight"
                tone="warning"
            />
            <StatCard
                label="Entradas listadas"
                :value="String(estatisticas.total_entradas)"
                :icon="Repeat"
                tone="info"
            />
            <StatCard
                label="Saídas listadas"
                :value="String(estatisticas.total_saidas)"
                :icon="Repeat"
                tone="purple"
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
                    placeholder="Buscar por nome do membro..."
                    class="field-input pl-9"
                />
            </div>

            <div class="flex items-center gap-2">
                <label class="field-label whitespace-nowrap">De</label>
                <input v-model="filtros.de" type="date" class="field-input" />
            </div>
            <div class="flex items-center gap-2">
                <label class="field-label whitespace-nowrap">Até</label>
                <input v-model="filtros.ate" type="date" class="field-input" />
            </div>

            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="limpar"
            >
                Limpar
            </button>
        </section>

        <div class="grid gap-5 xl:grid-cols-2">
            <!-- Entradas -->
            <section class="adm-card overflow-hidden">
                <header
                    class="flex items-center gap-2 border-b border-[color:var(--border-soft)] px-4 py-3"
                >
                    <ArrowDownLeft class="size-4 text-success" />
                    <h2 class="adm-title text-sm">Entradas</h2>
                    <span
                        class="ml-auto font-mono text-[10.5px] text-muted-foreground"
                    >
                        {{ entradas.length }}
                    </span>
                </header>

                <div class="overflow-x-auto">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Membro</th>
                                <th>Igreja anterior</th>
                                <th>Recebido em</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="entrada in entradas" :key="entrada.id">
                                <td>
                                    <Link
                                        :href="
                                            membrosRoutes.show.url(entrada.id)
                                        "
                                        class="font-medium hover:text-primary"
                                    >
                                        {{ entrada.nome }}
                                    </Link>
                                </td>
                                <td class="text-muted-foreground">
                                    <div class="flex flex-col">
                                        <span>{{ entrada.igreja ?? '—' }}</span>
                                        <span class="text-[11.5px]">
                                            {{ local(entrada) }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-muted-foreground">
                                    {{ formatarData(entrada.data) || '—' }}
                                </td>
                                <td>
                                    <StatusTag :tone="entrada.status_tom">
                                        {{ entrada.status_rotulo }}
                                    </StatusTag>
                                </td>
                            </tr>

                            <tr v-if="entradas.length === 0">
                                <td colspan="4" class="py-12 text-center">
                                    <ArrowDownLeft
                                        class="mx-auto mb-3 size-7 text-muted-foreground/40"
                                    />
                                    <p
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        Nenhuma entrada por transferência no
                                        período.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Saídas -->
            <section class="adm-card overflow-hidden">
                <header
                    class="flex items-center gap-2 border-b border-[color:var(--border-soft)] px-4 py-3"
                >
                    <ArrowUpRight class="size-4 text-warning" />
                    <h2 class="adm-title text-sm">Saídas</h2>
                    <span
                        class="ml-auto font-mono text-[10.5px] text-muted-foreground"
                    >
                        {{ saidas.length }}
                    </span>
                </header>

                <div class="overflow-x-auto">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Membro</th>
                                <th>Igreja de destino</th>
                                <th>Data</th>
                                <th class="text-right">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="saida in saidas" :key="saida.id">
                                <td>
                                    <Link
                                        :href="
                                            membrosRoutes.show.url(
                                                saida.membro_id,
                                            )
                                        "
                                        class="font-medium hover:text-primary"
                                    >
                                        {{ saida.nome ?? '—' }}
                                    </Link>
                                </td>
                                <td class="text-muted-foreground">
                                    <div class="flex flex-col">
                                        <span>{{ saida.igreja }}</span>
                                        <span class="text-[11.5px]">
                                            {{ local(saida) }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-muted-foreground">
                                    {{ formatarData(saida.data) }}
                                </td>
                                <td class="text-right">
                                    <MenuDeAcoes>
                                        <ItemDeAcao
                                            :icone="FileText"
                                            rotulo="Baixar carta em PDF"
                                            :href="
                                                transferenciasRoutes.carta.url(
                                                    saida.id,
                                                )
                                            "
                                            externo
                                        />
                                    </MenuDeAcoes>
                                </td>
                            </tr>

                            <tr v-if="saidas.length === 0">
                                <td colspan="4" class="py-12 text-center">
                                    <ArrowUpRight
                                        class="mx-auto mb-3 size-7 text-muted-foreground/40"
                                    />
                                    <p
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        Nenhuma saída registrada no período.
                                    </p>
                                    <p
                                        class="mt-1 text-[12px] text-muted-foreground"
                                    >
                                        Use "Transferir membro" no perfil do
                                        membro.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <p
            v-if="carregando"
            class="text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
        >
            Carregando...
        </p>
    </div>
</template>
