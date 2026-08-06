<script setup lang="ts">
import {
    ArcElement,
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import type { ChartData, ChartOptions } from 'chart.js';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Bar, Doughnut, Line } from 'vue-chartjs';

ChartJS.register(
    ArcElement,
    BarElement,
    CategoryScale,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
);

const props = withDefaults(
    defineProps<{
        titulo: string;
        descricao?: string;
        tipo: 'linha' | 'rosca' | 'barra' | 'barra-horizontal';
        rotulos: string[];
        /** Uma ou mais séries. Rosca usa só a primeira. */
        series: { nome: string; valores: number[] }[];
        /** Formata o valor no tooltip (moeda, por exemplo). */
        formatarValor?: (valor: number) => string;
        altura?: number;
    }>(),
    { altura: 260 },
);

/**
 * As cores vêm dos tokens `--chart-1..5` do design system, lidos do CSS em
 * tempo de execução — é assim que o gráfico acompanha o dark mode sem uma
 * segunda paleta escrita à mão.
 */
const cores = ref<string[]>([]);

function lerCores(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const estilo = getComputedStyle(document.documentElement);

    cores.value = [1, 2, 3, 4, 5].map((i) =>
        estilo.getPropertyValue(`--chart-${i}`).trim(),
    );
}

const corDoTexto = ref('#64748b');
const corDaGrade = ref('#e4e8ef');

function lerCoresDeApoio(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const estilo = getComputedStyle(document.documentElement);
    corDoTexto.value = estilo.getPropertyValue('--muted-foreground').trim();
    corDaGrade.value = estilo.getPropertyValue('--border').trim();
}

/** O tema pode mudar sem recarregar a página — o gráfico precisa acompanhar. */
let observador: MutationObserver | undefined;

onMounted(() => {
    lerCores();
    lerCoresDeApoio();

    observador = new MutationObserver(() => {
        lerCores();
        lerCoresDeApoio();
    });

    observador.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class'],
    });
});

onUnmounted(() => observador?.disconnect());

const temDados = computed(() =>
    props.series.some((serie) => serie.valores.some((v) => v !== 0)),
);

const dados = computed<ChartData<'bar' | 'line' | 'doughnut'>>(() => ({
    labels: props.rotulos,
    datasets: props.series.map((serie, i) => ({
        label: serie.nome,
        data: serie.valores,
        backgroundColor:
            props.tipo === 'rosca'
                ? props.rotulos.map(
                      (_, j) => cores.value[j % cores.value.length],
                  )
                : cores.value[i % cores.value.length],
        borderColor: cores.value[i % cores.value.length],
        borderWidth: props.tipo === 'linha' ? 2 : 0,
        borderRadius: props.tipo === 'rosca' ? 0 : 6,
        tension: 0.35,
        fill: false,
        pointRadius: 3,
    })),
}));

const opcoes = computed<ChartOptions<'bar' | 'line' | 'doughnut'>>(() => {
    const formatar = props.formatarValor ?? ((v: number) => String(v));

    return {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: props.tipo === 'barra-horizontal' ? 'y' : 'x',
        plugins: {
            legend: {
                display: props.tipo === 'rosca' || props.series.length > 1,
                position: props.tipo === 'rosca' ? 'right' : 'top',
                labels: {
                    color: corDoTexto.value,
                    boxWidth: 12,
                    font: { size: 11 },
                },
            },
            tooltip: {
                callbacks: {
                    label: (contexto) =>
                        `${contexto.dataset.label ?? contexto.label}: ${formatar(Number(contexto.parsed.y ?? contexto.parsed))}`,
                },
            },
        },
        scales:
            props.tipo === 'rosca'
                ? undefined
                : {
                      x: {
                          ticks: {
                              color: corDoTexto.value,
                              font: { size: 10 },
                          },
                          grid: { color: corDaGrade.value },
                      },
                      y: {
                          beginAtZero: true,
                          ticks: {
                              color: corDoTexto.value,
                              font: { size: 10 },
                          },
                          grid: { color: corDaGrade.value },
                      },
                  },
    };
});
</script>

<template>
    <section class="adm-card flex flex-col p-5">
        <header class="mb-4">
            <h2 class="adm-title text-sm">{{ titulo }}</h2>
            <p v-if="descricao" class="text-[12px] text-muted-foreground">
                {{ descricao }}
            </p>
        </header>

        <div v-if="!temDados" class="grid flex-1 place-items-center py-10">
            <p class="text-[13px] text-muted-foreground">
                Ainda não há dados suficientes para este gráfico.
            </p>
        </div>

        <div v-else :style="{ height: `${altura}px` }">
            <Line
                v-if="tipo === 'linha'"
                :data="dados as ChartData<'line'>"
                :options="opcoes as ChartOptions<'line'>"
            />
            <Doughnut
                v-else-if="tipo === 'rosca'"
                :data="dados as ChartData<'doughnut'>"
                :options="opcoes as ChartOptions<'doughnut'>"
            />
            <Bar
                v-else
                :data="dados as ChartData<'bar'>"
                :options="opcoes as ChartOptions<'bar'>"
            />
        </div>
    </section>
</template>
