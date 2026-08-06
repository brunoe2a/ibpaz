<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChefHat,
    Download,
    Droplets,
    FileSpreadsheet,
    FileText,
    HeartHandshake,
    UsersRound,
    Wrench,
} from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import * as calendarioRoutes from '@/routes/calendario';
import * as cozinhaRoutes from '@/routes/cozinha';
import * as membrosRel from '@/routes/relatorios/membros';
import * as batismoRel from '@/routes/relatorios/batismo';
import * as manutencaoRel from '@/routes/relatorios/manutencao';
import * as eventosRel from '@/routes/relatorios/eventos';

const props = defineProps<{
    congregacoes: OpcaoCongregacao[];
    opcoes: {
        status_membro: { value: string; label: string }[];
        formas_entrada: { value: string; label: string }[];
    };
    ano_atual: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Relatórios', href: '/relatorios' }],
    },
});

const { pode } = usePermissoes();

/**
 * Filtros compartilhados por todos os relatórios.
 *
 * Um só conjunto porque é assim que a secretaria pensa: "quero os relatórios
 * desta congregação, deste período". Cada cartão usa o que lhe serve.
 */
const filtros = reactive({
    congregacao_id: '',
    de: `${props.ano_atual}-01-01`,
    ate: `${props.ano_atual}-12-31`,
    mes: String(new Date().getMonth() + 1),
    ano: String(props.ano_atual),
    status: '',
    forma_entrada: '',
});

/** Monta a querystring só com o que o relatório pede. */
function comFiltros(url: string, campos: (keyof typeof filtros)[]): string {
    const parametros = new URLSearchParams();

    for (const campo of campos) {
        const valor = filtros[campo];

        if (valor !== '') {
            parametros.set(campo, String(valor));
        }
    }

    const query = parametros.toString();

    return query === '' ? url : `${url}?${query}`;
}

type Relatorio = {
    titulo: string;
    descricao: string;
    url: string;
    formato: 'PDF' | 'Excel';
};

type Grupo = {
    titulo: string;
    icone: typeof UsersRound;
    permissao: string;
    relatorios: Relatorio[];
};

const grupos = computed<Grupo[]>(() => [
    {
        titulo: 'Membros',
        icone: UsersRound,
        permissao: 'membros.visualizar',
        relatorios: [
            {
                titulo: 'Listagem completa',
                descricao:
                    'Todos os membros, com os filtros de status e forma de entrada.',
                url: comFiltros(membrosRel.excel.url(), [
                    'congregacao_id',
                    'status',
                    'forma_entrada',
                ]),
                formato: 'Excel',
            },
            {
                titulo: 'Aniversariantes do mês',
                descricao: 'Lista para o mural e para os avisos do culto.',
                url: comFiltros(membrosRel.aniversariantes.url(), [
                    'congregacao_id',
                    'mes',
                ]),
                formato: 'PDF',
            },
            {
                titulo: 'Membros por departamento',
                descricao:
                    'Quem está em cada departamento, com função e data de entrada.',
                url: comFiltros(membrosRel.porDepartamento.url(), [
                    'congregacao_id',
                ]),
                formato: 'PDF',
            },
            {
                titulo: 'Membros sem departamento',
                descricao:
                    'Quem ainda não serve em nenhum lugar — a lista do convite.',
                url: comFiltros(membrosRel.semDepartamento.url(), [
                    'congregacao_id',
                ]),
                formato: 'PDF',
            },
            {
                titulo: 'Entradas e saídas',
                descricao:
                    'Quem entrou (batismo/transferência) e quem saiu no período.',
                url: comFiltros(membrosRel.entradasESaidas.url(), [
                    'congregacao_id',
                    'de',
                    'ate',
                ]),
                formato: 'PDF',
            },
        ],
    },
    {
        titulo: 'Batismo',
        icone: Droplets,
        permissao: 'batismo.visualizar',
        relatorios: [
            {
                titulo: 'Turmas de batismo',
                descricao: 'Candidatos, aulas e batizados por turma.',
                url: batismoRel.turmas.url(),
                formato: 'PDF',
            },
            {
                titulo: 'Batizados no período',
                descricao: 'Com local, turma, presença e se virou membro.',
                url: comFiltros(batismoRel.batizados.url(), [
                    'congregacao_id',
                    'de',
                    'ate',
                ]),
                formato: 'PDF',
            },
        ],
    },
    {
        titulo: 'Departamentos',
        icone: HeartHandshake,
        permissao: 'departamentos.visualizar',
        relatorios: [
            {
                titulo: 'Participantes por departamento',
                descricao:
                    'A mesma lista do relatório de membros, organizada para o líder.',
                url: comFiltros(membrosRel.porDepartamento.url(), [
                    'congregacao_id',
                ]),
                formato: 'PDF',
            },
        ],
    },
    {
        titulo: 'Manutenção',
        icone: Wrench,
        permissao: 'manutencao.visualizar',
        relatorios: [
            {
                titulo: 'Chamados e custos por setor',
                descricao:
                    'Chamados do período com prioridade, situação e custo total.',
                url: comFiltros(manutencaoRel.porSetor.url(), [
                    'congregacao_id',
                    'de',
                    'ate',
                ]),
                formato: 'PDF',
            },
        ],
    },
    {
        titulo: 'Cozinha',
        icone: ChefHat,
        permissao: 'cozinha.visualizar',
        relatorios: [
            {
                titulo: 'Escala mensal',
                descricao:
                    'A mesma escala da tela da cozinha, pronta para a parede.',
                url: cozinhaRoutes.pdf.url({
                    query: {
                        mes: `${filtros.ano}-${String(filtros.mes).padStart(2, '0')}`,
                        congregacao_id: filtros.congregacao_id,
                    },
                }),
                formato: 'PDF',
            },
        ],
    },
    {
        titulo: 'Eventos',
        icone: CalendarDays,
        permissao: 'eventos.visualizar',
        relatorios: [
            {
                titulo: 'Consolidado financeiro',
                descricao: 'Entradas, saídas e saldo de cada evento do ano.',
                url: comFiltros(eventosRel.consolidado.url(), [
                    'congregacao_id',
                    'ano',
                ]),
                formato: 'PDF',
            },
        ],
    },
    {
        titulo: 'Calendário',
        icone: CalendarDays,
        permissao: 'calendario.visualizar',
        relatorios: [
            {
                titulo: 'Programação anual',
                descricao:
                    'A agenda do ano inteiro, mês a mês, para a liderança.',
                url: calendarioRoutes.pdf.url({ query: { ano: filtros.ano } }),
                formato: 'PDF',
            },
        ],
    },
]);

const gruposVisiveis = computed(() =>
    grupos.value.filter((grupo) => pode(grupo.permissao)),
);

const MESES = [
    'Janeiro',
    'Fevereiro',
    'Março',
    'Abril',
    'Maio',
    'Junho',
    'Julho',
    'Agosto',
    'Setembro',
    'Outubro',
    'Novembro',
    'Dezembro',
];
</script>

<template>
    <Head title="Relatórios" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Central de "
            title-accent="relatórios"
            description="Cada relatório sai com os filtros escolhidos aqui embaixo, em PDF para imprimir ou Excel para trabalhar."
        />

        <!-- Filtros compartilhados -->
        <section class="adm-card p-5">
            <p class="adm-eyebrow mb-3">Filtros</p>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label class="field-label">Congregação</label>
                    <CongregacaoSelect
                        :model-value="
                            filtros.congregacao_id === ''
                                ? null
                                : Number(filtros.congregacao_id)
                        "
                        :congregacoes="congregacoes"
                        class="mt-1"
                        permitir-todas
                        :somente-ativas="false"
                        @update:model-value="
                            (v) =>
                                (filtros.congregacao_id =
                                    v === null ? '' : String(v))
                        "
                    />
                </div>

                <div>
                    <label class="field-label" for="rel-de">Período — de</label>
                    <input
                        id="rel-de"
                        v-model="filtros.de"
                        type="date"
                        class="field-input mt-1"
                    />
                </div>
                <div>
                    <label class="field-label" for="rel-ate">até</label>
                    <input
                        id="rel-ate"
                        v-model="filtros.ate"
                        type="date"
                        class="field-input mt-1"
                    />
                </div>

                <div>
                    <label class="field-label" for="rel-ano">Ano</label>
                    <input
                        id="rel-ano"
                        v-model="filtros.ano"
                        type="number"
                        min="2000"
                        max="2100"
                        class="field-input mt-1"
                    />
                </div>

                <div>
                    <label class="field-label" for="rel-mes">Mês</label>
                    <select
                        id="rel-mes"
                        v-model="filtros.mes"
                        class="field-input mt-1"
                    >
                        <option
                            v-for="(nome, i) in MESES"
                            :key="nome"
                            :value="i + 1"
                        >
                            {{ nome }}
                        </option>
                    </select>
                </div>

                <div>
                    <label class="field-label" for="rel-status">
                        Status do membro
                    </label>
                    <select
                        id="rel-status"
                        v-model="filtros.status"
                        class="field-input mt-1"
                    >
                        <option value="">Todos</option>
                        <option
                            v-for="status in opcoes.status_membro"
                            :key="status.value"
                            :value="status.value"
                        >
                            {{ status.label }}
                        </option>
                    </select>
                </div>

                <div>
                    <label class="field-label" for="rel-entrada">
                        Forma de entrada
                    </label>
                    <select
                        id="rel-entrada"
                        v-model="filtros.forma_entrada"
                        class="field-input mt-1"
                    >
                        <option value="">Todas</option>
                        <option
                            v-for="forma in opcoes.formas_entrada"
                            :key="forma.value"
                            :value="forma.value"
                        >
                            {{ forma.label }}
                        </option>
                    </select>
                </div>
            </div>
        </section>

        <!-- Grupos -->
        <section
            v-for="grupo in gruposVisiveis"
            :key="grupo.titulo"
            class="flex flex-col gap-3"
        >
            <div class="flex items-center gap-2">
                <component :is="grupo.icone" class="size-4 text-primary" />
                <h2 class="adm-eyebrow">{{ grupo.titulo }}</h2>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <a
                    v-for="relatorio in grupo.relatorios"
                    :key="relatorio.titulo"
                    :href="relatorio.url"
                    class="adm-card flex flex-col gap-2 p-5 transition-[transform,box-shadow] hover:-translate-y-0.5 hover:shadow-lg"
                >
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="adm-title text-sm">
                            {{ relatorio.titulo }}
                        </h3>
                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-1 text-[10.5px] font-semibold"
                            :class="
                                relatorio.formato === 'PDF'
                                    ? 'bg-danger-soft text-destructive'
                                    : 'bg-success-soft text-success'
                            "
                        >
                            <component
                                :is="
                                    relatorio.formato === 'PDF'
                                        ? FileText
                                        : FileSpreadsheet
                                "
                                class="size-3"
                            />
                            {{ relatorio.formato }}
                        </span>
                    </div>

                    <p
                        class="text-[12.5px] leading-relaxed text-muted-foreground"
                    >
                        {{ relatorio.descricao }}
                    </p>

                    <span
                        class="mt-auto inline-flex items-center gap-1.5 pt-2 text-[12.5px] font-medium text-primary"
                    >
                        <Download class="size-3.5" />
                        Baixar
                    </span>
                </a>
            </div>
        </section>
    </div>
</template>
