<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Baby,
    Boxes,
    CalendarDays,
    ChefHat,
    Download,
    Droplets,
    FileSpreadsheet,
    FileText,
    HeartHandshake,
    Landmark,
    Network,
    UsersRound,
    Wrench,
} from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import PageHero from '@/components/PageHero.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import * as calendarioRoutes from '@/routes/calendario';
import financeiro from '@/routes/financeiro';
import patrimonioRoutes from '@/routes/patrimonio';
import pgRoutes from '@/routes/pg';
import * as infantilRoutes from '@/routes/infantil';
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

const financeiros: [string, string, string, (keyof typeof filtros)[]][] = [
    [
        'Fluxo de caixa',
        'Dia a dia, com saldo acumulado.',
        'fluxo-de-caixa',
        ['congregacao_id', 'de', 'ate'],
    ],
    [
        'Receitas e despesas',
        'Demonstrativo por conta do plano.',
        'demonstrativo',
        ['congregacao_id', 'de', 'ate'],
    ],
    [
        'Balancete mensal',
        'Para o conselho fiscal. Usa o mês e o ano.',
        'balancete',
        ['congregacao_id', 'mes', 'ano'],
    ],
    [
        'Prestação de contas',
        'Para a assembleia, em linguagem simples e sem nomes.',
        'prestacao-de-contas',
        ['congregacao_id', 'de', 'ate'],
    ],
    [
        'Contas a pagar por vencimento',
        'O que está em aberto no período.',
        'contas-por-vencimento',
        ['congregacao_id', 'de', 'ate'],
    ],
    [
        'Contas a pagar por fornecedor',
        'Total em aberto por fornecedor.',
        'contas-por-fornecedor',
        ['congregacao_id', 'de', 'ate'],
    ],
    [
        'Despesas por departamento',
        'Quanto cada departamento gastou.',
        'despesas-por-departamento',
        ['congregacao_id', 'de', 'ate'],
    ],
];

function relatorioFinanceiro(
    [titulo, descricao, chave, campos]: (typeof financeiros)[number],
    formato: 'PDF' | 'Excel',
): Relatorio {
    const url = comFiltros(financeiro.relatorios.url(chave), campos);

    return {
        titulo,
        descricao,
        formato,
        url:
            formato === 'PDF'
                ? url
                : `${url}${url.includes('?') ? '&' : '?'}formato=excel`,
    };
}

const relatoriosDePatrimonio = [
    ['Inventário por setor', 'Bens em uso por setor.', 'por-setor'],
    ['Inventário por categoria', 'Bens em uso por categoria.', 'por-categoria'],
    ['Bens baixados', 'Baixas, com motivo.', 'baixados'],
    ['Empréstimos em aberto', 'Com quem está cada bem.', 'emprestimos'],
    ...(pode('patrimonio.editar') || pode('financeiro.visualizar')
        ? [
              [
                  'Valor total e depreciado',
                  'Depreciação linear, só para consulta.',
                  'valor',
              ],
          ]
        : []),
];

const grupos = computed<Grupo[]>(() => [
    {
        titulo: 'Patrimônio',
        icone: Boxes,
        permissao: 'patrimonio.visualizar',
        relatorios: relatoriosDePatrimonio.flatMap(
            ([titulo, descricao, chave]) =>
                (['PDF', 'Excel'] as const).map((formato) => {
                    const url = comFiltros(
                        patrimonioRoutes.relatorios.url(chave),
                        ['congregacao_id'],
                    );

                    return {
                        titulo,
                        descricao,
                        formato,
                        url:
                            formato === 'PDF'
                                ? url
                                : `${url}${url.includes('?') ? '&' : '?'}formato=excel`,
                    };
                }),
        ),
    },
    {
        titulo: 'Pequenos grupos',
        icone: Network,
        permissao: 'pequenos-grupos.visualizar',
        relatorios: [
            {
                titulo: 'Grupos e participantes',
                descricao: 'Planilha de todos os PGs.',
                formato: 'Excel' as const,
                url: pgRoutes.excel.url(),
            },
        ],
    },
    {
        titulo: 'Departamento infantil',
        icone: Baby,
        permissao: 'infantil.exportar',
        relatorios: [
            [
                'Presença por sala',
                'Check-ins e crianças no período.',
                'presenca',
            ],
            ['Lotação', 'Maior presença de cada sala.', 'lotacao'],
            ['Ausentes', 'Sem check-in há 4 semanas.', 'ausentes'],
        ].flatMap(([titulo, descricao, chave]) =>
            (['PDF', 'Excel'] as const).map((formato) => ({
                titulo,
                descricao,
                formato,
                url: `${comFiltros(infantilRoutes.relatorios.url(chave), ['congregacao_id', 'de', 'ate'])}${formato === 'Excel' ? '&formato=excel' : ''}`,
            })),
        ),
    },
    {
        titulo: 'Financeiro',
        icone: Landmark,
        permissao: 'financeiro.visualizar',
        relatorios: financeiros.flatMap((item) => [
            relatorioFinanceiro(item, 'PDF'),
            relatorioFinanceiro(item, 'Excel'),
        ]),
    },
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

/** Os meses viram opções 1..12 — o filtro guarda o número como texto. */
const opcoesDeMes = computed(() =>
    MESES.map((nome, i) => ({ value: String(i + 1), label: nome })),
);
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
                    <div id="rel-mes" class="mt-1">
                        <SimpleSelect
                            v-model="filtros.mes"
                            :options="opcoesDeMes"
                        />
                    </div>
                </div>

                <div>
                    <label class="field-label" for="rel-status">
                        Status do membro
                    </label>
                    <div id="rel-status" class="mt-1">
                        <SimpleSelect
                            v-model="filtros.status"
                            :options="[...opcoes.status_membro]"
                            allow-empty
                            empty-label="Todos"
                            placeholder="Todos"
                        />
                    </div>
                </div>

                <div>
                    <label class="field-label" for="rel-entrada">
                        Forma de entrada
                    </label>
                    <div id="rel-entrada" class="mt-1">
                        <SimpleSelect
                            v-model="filtros.forma_entrada"
                            :options="[...opcoes.formas_entrada]"
                            allow-empty
                            empty-label="Todas"
                            placeholder="Todas"
                        />
                    </div>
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
