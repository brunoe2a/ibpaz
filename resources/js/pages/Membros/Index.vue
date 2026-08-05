<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Cake,
    Droplets,
    FileSpreadsheet,
    Search,
    UserPlus,
    UserRound,
    UsersRound,
} from 'lucide-vue-next';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { formatarTelefone } from '@/lib/mascaras';
import * as membrosRoutes from '@/routes/membros';

type MembroDaLista = {
    id: number;
    nome: string;
    foto_url: string | null;
    celular: string | null;
    congregacao_nome: string | null;
    forma_entrada_rotulo: string;
    forma_entrada_tom: string;
    status: string;
    status_rotulo: string;
    status_tom: string;
    idade: number | null;
};

const props = defineProps<{
    membros: {
        data: MembroDaLista[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        busca: string;
        congregacao_id: string;
        status: string;
        forma_entrada: string;
        aniversariantes: string;
    };
    congregacoes: OpcaoCongregacao[];
    opcoes: {
        status: { value: string; label: string }[];
        formas_entrada: { value: string; label: string }[];
    };
    estatisticas: {
        ativos: number;
        batizados_no_ano: number;
        novos_no_ano: number;
        aniversariantes_do_mes: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Membros', href: '/membros' }],
    },
});

const { pode } = usePermissoes();

const { filtros, carregando, limpar } = useFiltrosListagem(
    membrosRoutes.index.url(),
    { ...props.filtros },
    { only: ['membros', 'filtros', 'estatisticas'] },
);

/** O select de congregação trabalha com número; o filtro viaja como string. */
function definirCongregacao(valor: number | null): void {
    filtros.congregacao_id = valor === null ? '' : String(valor);
}

/** Atalho do StatCard de aniversariantes. */
function alternarAniversariantes(): void {
    filtros.aniversariantes = filtros.aniversariantes === 'mes' ? '' : 'mes';
}

function exportar(): void {
    // Download normal (não é navegação Inertia): leva os filtros na URL para a
    // planilha sair igual ao que está na tela.
    window.location.href = membrosRoutes.exportar.url({
        query: { ...filtros },
    });
}

function abrirMembro(id: number): void {
    router.visit(membrosRoutes.show.url(id));
}
</script>

<template>
    <Head title="Membros" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Membros da "
            title-accent="IBPaz"
            description="A ficha completa de cada membro — dados pessoais, batismo, família e vida na igreja."
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="exportar"
                >
                    <FileSpreadsheet class="size-4" />
                    Exportar Excel
                </button>
                <Link
                    v-if="pode('membros.cadastrar')"
                    :href="membrosRoutes.create.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                >
                    <UserPlus class="size-4" />
                    Novo membro
                </Link>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Membros ativos"
                :value="String(estatisticas.ativos)"
                :icon="UsersRound"
                tone="primary"
            />
            <StatCard
                label="Batizados no ano"
                :value="String(estatisticas.batizados_no_ano)"
                :icon="Droplets"
                tone="info"
            />
            <StatCard
                label="Novos no ano"
                :value="String(estatisticas.novos_no_ano)"
                :icon="UserPlus"
                tone="success"
            />
            <button
                type="button"
                class="text-left"
                @click="alternarAniversariantes"
            >
                <StatCard
                    label="Aniversariantes do mês"
                    :value="String(estatisticas.aniversariantes_do_mes)"
                    :icon="Cake"
                    tone="purple"
                    :footer="
                        filtros.aniversariantes === 'mes'
                            ? 'Filtro ativo — clique para limpar'
                            : 'Clique para filtrar a lista'
                    "
                />
            </button>
        </div>

        <section class="adm-card overflow-hidden">
            <div
                class="flex flex-col gap-3 border-b border-[color:var(--border-soft)] p-4 xl:flex-row xl:items-center"
            >
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por nome, celular ou e-mail..."
                        class="field-input pl-9"
                    />
                </div>

                <div class="xl:w-56">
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

                <select v-model="filtros.status" class="field-input xl:w-44">
                    <option value="">Todos os status</option>
                    <option
                        v-for="status in opcoes.status"
                        :key="status.value"
                        :value="status.value"
                    >
                        {{ status.label }}
                    </option>
                </select>

                <select
                    v-model="filtros.forma_entrada"
                    class="field-input xl:w-48"
                >
                    <option value="">Todas as entradas</option>
                    <option
                        v-for="forma in opcoes.formas_entrada"
                        :key="forma.value"
                        :value="forma.value"
                    >
                        {{ forma.label }}
                    </option>
                </select>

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
                            <th>Membro</th>
                            <th>Celular</th>
                            <th>Congregação</th>
                            <th>Entrada</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="membro in membros.data"
                            :key="membro.id"
                            class="cursor-pointer"
                            @click="abrirMembro(membro.id)"
                        >
                            <td>
                                <div class="flex items-center gap-3">
                                    <AvatarPessoa
                                        :nome="membro.nome"
                                        :url="membro.foto_url"
                                    />
                                    <div class="flex min-w-0 flex-col">
                                        <span class="truncate font-medium">{{
                                            membro.nome
                                        }}</span>
                                        <span
                                            v-if="membro.idade !== null"
                                            class="text-[12px] text-muted-foreground"
                                        >
                                            {{ membro.idade }} anos
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="text-muted-foreground">
                                {{ formatarTelefone(membro.celular) || '—' }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ membro.congregacao_nome ?? '—' }}
                            </td>
                            <td>
                                <StatusTag :tone="membro.forma_entrada_tom">
                                    {{ membro.forma_entrada_rotulo }}
                                </StatusTag>
                            </td>
                            <td>
                                <StatusTag :tone="membro.status_tom">
                                    {{ membro.status_rotulo }}
                                </StatusTag>
                            </td>
                        </tr>

                        <tr v-if="membros.data.length === 0">
                            <td colspan="5" class="py-14 text-center">
                                <UserRound
                                    class="mx-auto mb-3 size-8 text-muted-foreground/40"
                                />
                                <p class="font-medium">
                                    Nenhum membro encontrado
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
                :links="membros.links"
                :de="membros.from"
                :ate="membros.to"
                :total="membros.total"
            />

            <div
                v-if="carregando"
                class="border-t border-[color:var(--border-soft)] px-4 py-2 text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
            >
                Carregando...
            </div>
        </section>
    </div>
</template>
