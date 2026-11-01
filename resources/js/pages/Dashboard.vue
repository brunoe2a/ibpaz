<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Baby,
    BookOpen,
    Boxes,
    Cake,
    CalendarClock,
    CalendarDays,
    ChefHat,
    Droplets,
    GraduationCap,
    Landmark,
    Network,
    UserPlus,
    UsersRound,
    Wrench,
} from 'lucide-vue-next';
import MinhasTarefas from '@/components/tarefas/MinhasTarefas.vue';
import type { TarefaResumida } from '@/components/tarefas/MinhasTarefas.vue';
import MuralDeRecados from '@/components/MuralDeRecados.vue';
import type { RecadoDoMural } from '@/components/MuralDeRecados.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import GraficoCard from '@/components/GraficoCard.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { dashboard } from '@/routes';
import * as calendarioRoutes from '@/routes/calendario';
import * as cozinhaRoutes from '@/routes/cozinha';
import { formatarMoeda } from '@/lib/mascaras';
import * as manutencaoRoutes from '@/routes/manutencao';
import * as membrosRoutes from '@/routes/membros';

type Serie = { rotulos: string[]; valores: number[] };

defineProps<{
    saudacao: string;
    recados: RecadoDoMural[];
    minhas_tarefas: TarefaResumida[];
    membros: {
        ativos: number;
        novos_no_mes: number;
        delta: number;
        batizados_no_ano: number;
    } | null;
    crescimento: Serie | null;
    formas_entrada: Serie | null;
    departamentos: Serie | null;
    eventos_financeiro: {
        rotulos: string[];
        entradas: number[];
        saidas: number[];
    } | null;
    batismo: { em_aulas: number } | null;
    patrimonio: { ativos: number; aguardando: number } | null;
    visitantes_mes: number | null;
    tesouraria: {
        saldo: string;
        resultado_mes: string;
        contas_semana: number;
    } | null;
    ebd_presentes: number | null;
    pgs_pendentes: number | null;
    criancas_presentes: number | null;
    manutencao: {
        abertos: number;
        urgentes: number;
        concluidos_no_mes: number;
    } | null;
    aniversariantes:
        | {
              id: number;
              nome: string;
              dia: number;
              data: string;
              nesta_semana: boolean;
          }[]
        | null;
    proximas_programacoes:
        | {
              id: number;
              titulo: string;
              tipo: string;
              cor: string;
              data: string;
              hora: string | null;
              local: string | null;
          }[]
        | null;
    proxima_escala: {
        data: string;
        turno: string;
        responsavel: string;
        equipe: string[];
    } | null;
    ultimos_chamados:
        | {
              id: number;
              titulo: string;
              setor: string | null;
              prioridade: string;
              prioridade_tom: string;
              status: string;
              status_tom: string;
          }[]
        | null;
    congregacoes: OpcaoCongregacao[];
    filtros: { congregacao_id: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: '/dashboard' }],
    },
});

function definirCongregacao(valor: number | null): void {
    router.get(
        dashboard.url(),
        { congregacao_id: valor === null ? '' : String(valor) },
        { preserveState: true, preserveScroll: true },
    );
}

function moeda(valor: number): string {
    return valor.toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });
}

/** Delta formatado com sinal — o StatCard mostra a seta pelo `deltaDirection`. */
function rotuloDoDelta(delta: number): string {
    return delta > 0 ? `+${delta}` : String(delta);
}

function direcaoDoDelta(delta: number): 'up' | 'down' | 'steady' {
    if (delta > 0) {
        return 'up';
    }

    return delta < 0 ? 'down' : 'steady';
}
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="saudacao"
            description="Visão geral da Igreja Batista da Paz — membros, batismos, agenda, cozinha e manutenção."
        >
            <template #actions>
                <div class="w-64">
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
            </template>
        </PageHero>

        <!-- Indicadores -->
        <MuralDeRecados :recados="recados" />
        <MinhasTarefas :tarefas="minhas_tarefas" />

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                v-if="membros"
                label="Membros ativos"
                :value="String(membros.ativos)"
                :icon="UsersRound"
                tone="primary"
                :delta="rotuloDoDelta(membros.delta)"
                :delta-direction="direcaoDoDelta(membros.delta)"
                :footer="`${membros.novos_no_mes} novo(s) neste mês`"
            />
            <StatCard
                v-if="membros"
                label="Batizados no ano"
                :value="String(membros.batizados_no_ano)"
                :icon="Droplets"
                tone="info"
            />
            <StatCard
                v-if="batismo"
                label="Em aulas de batismo"
                :value="String(batismo.em_aulas)"
                :icon="GraduationCap"
                tone="purple"
            />
            <StatCard
                v-if="tesouraria"
                label="Saldo em contas"
                :value="formatarMoeda(tesouraria.saldo)"
                :icon="Landmark"
                tone="success"
                :footer="`Resultado do mês: ${formatarMoeda(tesouraria.resultado_mes)}`"
            />
            <StatCard
                v-if="tesouraria"
                label="Contas nesta semana"
                :value="String(tesouraria.contas_semana)"
                :icon="CalendarClock"
                tone="warning"
            />
            <StatCard
                v-if="visitantes_mes !== null"
                label="Visitantes no mês"
                :value="String(visitantes_mes)"
                :icon="UserPlus"
                tone="info"
            />
            <StatCard
                v-if="ebd_presentes !== null"
                label="Presentes na EBD"
                :value="String(ebd_presentes)"
                :icon="BookOpen"
                footer="Último domingo"
            />
            <StatCard
                v-if="pgs_pendentes !== null"
                label="PGs sem relatório"
                :value="String(pgs_pendentes)"
                :icon="Network"
                :tone="pgs_pendentes > 0 ? 'warning' : 'success'"
            />
            <StatCard
                v-if="criancas_presentes !== null && criancas_presentes > 0"
                label="Crianças agora"
                :value="String(criancas_presentes)"
                :icon="Baby"
                tone="purple"
            />
            <StatCard
                v-if="patrimonio"
                label="Bens em uso"
                :value="String(patrimonio.ativos)"
                :icon="Boxes"
                :footer="
                    patrimonio.aguardando > 0
                        ? `${patrimonio.aguardando} aguardando tombamento`
                        : undefined
                "
            />
            <StatCard
                v-if="manutencao"
                label="Chamados abertos"
                :value="String(manutencao.abertos)"
                :icon="manutencao.urgentes > 0 ? AlertTriangle : Wrench"
                :tone="
                    manutencao.urgentes > 0
                        ? 'danger'
                        : manutencao.abertos > 0
                          ? 'warning'
                          : 'success'
                "
                :footer="
                    manutencao.urgentes > 0
                        ? `${manutencao.urgentes} urgente(s)`
                        : `${manutencao.concluidos_no_mes} concluído(s) no mês`
                "
            />
        </div>

        <!-- Gráficos -->
        <div class="grid gap-5 xl:grid-cols-2">
            <GraficoCard
                v-if="crescimento"
                titulo="Crescimento de membros"
                descricao="Novos cadastros por mês, últimos 12 meses"
                tipo="linha"
                :rotulos="crescimento.rotulos"
                :series="[
                    { nome: 'Novos membros', valores: crescimento.valores },
                ]"
            />
            <GraficoCard
                v-if="formas_entrada"
                titulo="Membros por forma de entrada"
                descricao="Como cada membro chegou à igreja"
                tipo="rosca"
                :rotulos="formas_entrada.rotulos"
                :series="[{ nome: 'Membros', valores: formas_entrada.valores }]"
            />
            <GraficoCard
                v-if="departamentos"
                titulo="Participantes por departamento"
                descricao="Top 10 — somente participações ativas"
                tipo="barra-horizontal"
                :rotulos="departamentos.rotulos"
                :series="[
                    { nome: 'Participantes', valores: departamentos.valores },
                ]"
                :altura="320"
            />
            <GraficoCard
                v-if="eventos_financeiro"
                titulo="Eventos do ano"
                descricao="Receita e despesa por evento"
                tipo="barra"
                :rotulos="eventos_financeiro.rotulos"
                :series="[
                    { nome: 'Entradas', valores: eventos_financeiro.entradas },
                    { nome: 'Saídas', valores: eventos_financeiro.saidas },
                ]"
                :formatar-valor="moeda"
            />
        </div>

        <!-- Listas rápidas -->
        <div class="grid gap-5 xl:grid-cols-3">
            <!-- Aniversariantes -->
            <section v-if="aniversariantes" class="adm-card p-5">
                <div class="mb-4 flex items-center gap-2">
                    <Cake class="size-4 text-[var(--purple)]" />
                    <h2 class="adm-title text-sm">Aniversariantes do mês</h2>
                </div>

                <p
                    v-if="aniversariantes.length === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Nenhum aniversariante neste mês.
                </p>

                <ul v-else class="flex flex-col">
                    <li
                        v-for="pessoa in aniversariantes"
                        :key="pessoa.id"
                        class="flex items-center justify-between gap-3 border-b border-[color:var(--border-soft)] py-2 last:border-0"
                    >
                        <Link
                            :href="membrosRoutes.show.url(pessoa.id)"
                            class="min-w-0 truncate text-[13px] hover:text-primary"
                            :class="pessoa.nesta_semana ? 'font-semibold' : ''"
                        >
                            {{ pessoa.nome }}
                        </Link>
                        <span
                            class="shrink-0 font-mono text-[11px]"
                            :class="
                                pessoa.nesta_semana
                                    ? 'text-[var(--purple)]'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ pessoa.data }}
                        </span>
                    </li>
                </ul>
            </section>

            <!-- Próximas programações -->
            <section v-if="proximas_programacoes" class="adm-card p-5">
                <div class="mb-4 flex items-center gap-2">
                    <CalendarDays class="size-4 text-primary" />
                    <h2 class="adm-title text-sm">Próximos 7 dias</h2>
                    <Link
                        :href="calendarioRoutes.index.url()"
                        class="ml-auto text-[12px] font-medium text-primary"
                    >
                        Calendário
                    </Link>
                </div>

                <p
                    v-if="proximas_programacoes.length === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Nenhuma programação nos próximos dias.
                </p>

                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="programacao in proximas_programacoes"
                        :key="programacao.id"
                        class="flex items-start gap-2.5"
                    >
                        <span
                            class="mt-1.5 size-2 shrink-0 rounded-full"
                            :style="{ backgroundColor: programacao.cor }"
                            aria-hidden="true"
                        />
                        <div class="flex min-w-0 flex-col">
                            <span class="truncate text-[13px] font-medium">
                                {{ programacao.titulo }}
                            </span>
                            <span class="text-[11.5px] text-muted-foreground">
                                {{ programacao.data }}
                                <template v-if="programacao.hora">
                                    · {{ programacao.hora }}
                                </template>
                                <template v-if="programacao.local">
                                    · {{ programacao.local }}
                                </template>
                            </span>
                        </div>
                    </li>
                </ul>
            </section>

            <!-- Cozinha + Manutenção -->
            <div class="flex flex-col gap-5">
                <section v-if="proxima_escala !== null" class="adm-card p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <ChefHat class="size-4 text-warning" />
                        <h2 class="adm-title text-sm">Próxima escala</h2>
                        <Link
                            :href="cozinhaRoutes.index.url()"
                            class="ml-auto text-[12px] font-medium text-primary"
                        >
                            Cozinha
                        </Link>
                    </div>

                    <p class="text-[13px] font-medium">
                        {{ proxima_escala.data }} · {{ proxima_escala.turno }}
                    </p>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ proxima_escala.responsavel }}
                    </p>
                    <p
                        v-if="proxima_escala.equipe.length > 0"
                        class="mt-1.5 text-[12px] text-muted-foreground"
                    >
                        {{ proxima_escala.equipe.join(' · ') }}
                    </p>
                </section>

                <section v-if="ultimos_chamados" class="adm-card p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <Wrench class="size-4 text-muted-foreground" />
                        <h2 class="adm-title text-sm">Chamados na fila</h2>
                        <Link
                            :href="manutencaoRoutes.index.url()"
                            class="ml-auto text-[12px] font-medium text-primary"
                        >
                            Manutenção
                        </Link>
                    </div>

                    <p
                        v-if="ultimos_chamados.length === 0"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Nenhum chamado registrado.
                    </p>

                    <ul v-else class="flex flex-col gap-2">
                        <li
                            v-for="chamado in ultimos_chamados"
                            :key="chamado.id"
                            class="flex items-start justify-between gap-2"
                        >
                            <Link
                                :href="manutencaoRoutes.show.url(chamado.id)"
                                class="flex min-w-0 flex-col"
                            >
                                <span
                                    class="truncate text-[13px] hover:text-primary"
                                >
                                    {{ chamado.titulo }}
                                </span>
                                <span
                                    class="text-[11.5px] text-muted-foreground"
                                >
                                    {{ chamado.setor ?? '—' }}
                                </span>
                            </Link>
                            <StatusTag :tone="chamado.prioridade_tom">
                                {{ chamado.prioridade }}
                            </StatusTag>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </div>
</template>
