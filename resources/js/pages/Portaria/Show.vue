<script setup lang="ts">
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import {
    Camera,
    CameraOff,
    CheckCircle2,
    CircleAlert,
    Search,
    UsersRound,
    XCircle,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import * as portaria from '@/routes/portaria';

type Resultado = {
    veredito: 'liberado' | 'atencao' | 'recusado';
    titulo: string;
    detalhe: string | null;
    nome: string | null;
    tipo: string | null;
};

type LeitorDeQr = {
    start: () => Promise<void>;
    stop: () => void;
    destroy: () => void;
};

const props = defineProps<{
    evento: { id: number; nome: string; local: string | null };
    contagem: { confirmados: number; entraram: number; faltam: number };
    ultimas: { nome: string; hora: string }[];
    achados: {
        id: number;
        nome: string;
        tipo: string;
        status_rotulo: string;
        status_tom: string;
        confirmada: boolean;
    }[];
    pode_registrar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Portaria', href: '/portaria' },
            { title: 'Evento', href: '/portaria' },
        ],
    },
});

/** Tempo do verde na tela antes de voltar a ler. */
const ESPERA_DO_LIBERADO_MS = 2500;

const ESTILOS: Record<
    Resultado['veredito'],
    { fundo: string; icone: Component; vibracao: number[] }
> = {
    liberado: {
        fundo: 'bg-success-soft text-success-soft-foreground',
        icone: CheckCircle2,
        vibracao: [120],
    },
    atencao: {
        fundo: 'bg-warning-soft text-warning-soft-foreground',
        icone: CircleAlert,
        vibracao: [120, 80, 120],
    },
    recusado: {
        fundo: 'bg-danger-soft text-danger-soft-foreground',
        icone: XCircle,
        vibracao: [300, 100, 300],
    },
};

const page = usePage();

const video = ref<HTMLVideoElement | null>(null);
const campoDoLeitor = ref<HTMLInputElement | null>(null);
const leitor = ref<LeitorDeQr | null>(null);
const lendo = ref(false);
const erroDaCamera = ref<string | null>(null);
const processando = ref(false);
const resultado = ref<Resultado | null>(null);
const codigoDigitado = ref('');
const busca = ref('');

let retomada: ReturnType<typeof setTimeout> | undefined;

// Com mais de uma porta, a contagem precisa andar sozinha.
usePoll(15000, { only: ['contagem', 'ultimas'] });

const estilo = computed(() =>
    resultado.value ? ESTILOS[resultado.value.veredito] : null,
);

watch(
    () => (page.flash as { portaria?: Resultado }).portaria,
    (novo) => {
        if (!novo) {
            return;
        }

        resultado.value = novo;
        navigator.vibrate?.(ESTILOS[novo.veredito].vibracao);

        if (novo.veredito === 'liberado') {
            retomada = setTimeout(proximaLeitura, ESPERA_DO_LIBERADO_MS);
        }
    },
);

function motivoDaFalha(erro: unknown): string {
    const nome = (erro as { name?: string }).name;

    if (nome === 'NotAllowedError') {
        return 'O navegador não liberou a câmera. Permita o acesso nas configurações do site ou use a busca por nome.';
    }

    if (nome === 'NotReadableError' || nome === 'AbortError') {
        return 'A câmera está em uso por outro aplicativo. Feche o outro aplicativo e tente de novo.';
    }

    return window.isSecureContext
        ? 'Não foi possível abrir a câmera. Use a busca por nome.'
        : 'A câmera só funciona em endereço com HTTPS.';
}

/** Carregado sob demanda: quem usa leitor USB ou busca não paga o decodificador. */
async function ligarCamera(): Promise<void> {
    erroDaCamera.value = null;

    try {
        const { default: QrScanner } = await import('qr-scanner');

        if (!video.value) {
            return;
        }

        const instancia: LeitorDeQr = new QrScanner(
            video.value,
            (leitura: { data: string }) => ler(leitura.data),
            {
                highlightScanRegion: true,
                highlightCodeOutline: true,
                maxScansPerSecond: 4,
                returnDetailedScanResult: true,
            },
        );

        leitor.value = instancia;
        await instancia.start();
        lendo.value = true;
    } catch (erro) {
        // O leitor força o <video> a ficar visível, e sobraria um quadro preto.
        leitor.value?.destroy();
        leitor.value = null;
        erroDaCamera.value = motivoDaFalha(erro);
        lendo.value = false;
    }
}

function desligarCamera(): void {
    leitor.value?.stop();
    lendo.value = false;
}

/** Um QR por vez: sem a trava, a câmera mandaria a mesma leitura 4 vezes por segundo. */
function ler(codigo: string): void {
    if (processando.value || resultado.value) {
        return;
    }

    processando.value = true;
    leitor.value?.stop();

    router.post(
        portaria.validar.url(props.evento.id),
        { codigo },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                processando.value = false;
                codigoDigitado.value = '';
            },
        },
    );
}

function lerDigitado(): void {
    const codigo = codigoDigitado.value.trim();

    if (codigo === '') {
        return;
    }

    // O leitor USB não espera botão: a próxima pessoa da fila já está ali.
    clearTimeout(retomada);
    resultado.value = null;
    ler(codigo);
}

function proximaLeitura(): void {
    clearTimeout(retomada);
    resultado.value = null;

    if (lendo.value) {
        leitor.value?.start().catch(() => {
            lendo.value = false;
        });
    }

    void nextTick(() => campoDoLeitor.value?.focus());
}

function buscar(): void {
    router.get(
        portaria.show.url(props.evento.id),
        { busca: busca.value },
        {
            only: ['achados'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function registrar(id: number): void {
    if (processando.value) {
        return;
    }

    processando.value = true;
    leitor.value?.stop();

    router.post(
        portaria.registrar.url({ evento: props.evento.id, inscricao: id }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                processando.value = false;
            },
        },
    );
}

onMounted(() => campoDoLeitor.value?.focus());

onBeforeUnmount(() => {
    clearTimeout(retomada);
    leitor.value?.destroy();
});
</script>

<template>
    <Head title="Portaria" />

    <div class="flex flex-col gap-5 p-4 md:p-6">
        <PageHero
            :title="evento.nome"
            :description="evento.local ?? 'Conferência de credenciais'"
            eyebrow="Portaria"
        />

        <div class="grid grid-cols-3 gap-3">
            <StatCard
                label="Confirmados"
                compacto
                :value="String(contagem.confirmados)"
                :icon="UsersRound"
                tone="primary"
            />
            <StatCard
                label="Entraram hoje"
                compacto
                :value="String(contagem.entraram)"
                :icon="CheckCircle2"
                tone="success"
            />
            <StatCard
                label="Faltam"
                compacto
                :value="String(contagem.faltam)"
                :icon="CircleAlert"
                tone="warning"
            />
        </div>

        <section
            v-if="resultado && estilo"
            role="status"
            class="flex flex-col items-center gap-2 rounded-[14px] p-6 text-center"
            :class="estilo.fundo"
        >
            <component :is="estilo.icone" class="size-12" />
            <p class="adm-title text-2xl">{{ resultado.titulo }}</p>
            <p v-if="resultado.nome" class="text-lg font-semibold">
                {{ resultado.nome }}
                <span v-if="resultado.tipo" class="font-normal">
                    · {{ resultado.tipo }}
                </span>
            </p>
            <p v-if="resultado.detalhe" class="text-sm">
                {{ resultado.detalhe }}
            </p>
            <button
                type="button"
                class="mt-2 rounded-[10px] bg-card px-5 py-2.5 text-sm font-semibold text-foreground"
                @click="proximaLeitura"
            >
                Próxima leitura
            </button>
        </section>

        <div class="grid gap-5 lg:grid-cols-2">
            <section
                v-if="pode_registrar"
                class="adm-card flex flex-col gap-4 p-4"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 class="adm-title text-sm">Ler credencial</h2>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-[10px] bg-primary px-3 py-1.5 text-[12.5px] font-semibold text-primary-foreground"
                        @click="lendo ? desligarCamera() : ligarCamera()"
                    >
                        <component
                            :is="lendo ? CameraOff : Camera"
                            class="size-3.5"
                        />
                        {{ lendo ? 'Desligar câmera' : 'Ligar câmera' }}
                    </button>
                </div>

                <video
                    v-show="lendo"
                    ref="video"
                    class="aspect-square w-full rounded-[10px] bg-black object-cover"
                    muted
                    playsinline
                />

                <p v-if="erroDaCamera" class="field-error">
                    {{ erroDaCamera }}
                </p>

                <form @submit.prevent="lerDigitado">
                    <label class="field-label" for="portaria-codigo">
                        Leitor USB ou código
                    </label>
                    <input
                        id="portaria-codigo"
                        ref="campoDoLeitor"
                        v-model="codigoDigitado"
                        class="field-input mt-1"
                        autocomplete="off"
                        placeholder="Aponte o leitor para o QR"
                    />
                </form>
            </section>

            <section class="adm-card flex flex-col gap-4 p-4">
                <h2 class="adm-title text-sm">Buscar por nome</h2>

                <form class="flex gap-2" @submit.prevent="buscar">
                    <input
                        v-model="busca"
                        class="field-input"
                        autocomplete="off"
                        placeholder="Pelo menos 3 letras"
                        aria-label="Nome do inscrito"
                    />
                    <button
                        type="submit"
                        class="grid size-[42px] shrink-0 place-items-center rounded-[10px] border border-border text-muted-foreground"
                        aria-label="Buscar"
                    >
                        <Search class="size-4" />
                    </button>
                </form>

                <ul class="flex flex-col gap-2">
                    <li
                        v-for="achado in achados"
                        :key="achado.id"
                        class="flex items-center justify-between gap-3 rounded-[10px] border border-border px-3 py-2"
                    >
                        <div class="flex min-w-0 flex-col">
                            <span class="truncate text-sm font-medium">
                                {{ achado.nome }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                {{ achado.tipo }}
                            </span>
                        </div>
                        <button
                            v-if="achado.confirmada && pode_registrar"
                            type="button"
                            class="shrink-0 rounded-[10px] bg-primary px-3 py-1.5 text-[12.5px] font-semibold text-primary-foreground disabled:opacity-60"
                            :disabled="processando"
                            @click="registrar(achado.id)"
                        >
                            Registrar entrada
                        </button>
                        <StatusTag v-else :tone="achado.status_tom">
                            {{ achado.status_rotulo }}
                        </StatusTag>
                    </li>
                </ul>
            </section>
        </div>

        <section class="adm-card p-4">
            <h2 class="adm-title mb-3 text-sm">Últimas entradas</h2>
            <ul class="flex flex-col gap-1.5">
                <li
                    v-for="entrada in ultimas"
                    :key="`${entrada.nome}-${entrada.hora}`"
                    class="flex justify-between gap-3 text-sm"
                >
                    <span class="truncate">{{ entrada.nome }}</span>
                    <span class="text-muted-foreground">{{
                        entrada.hora
                    }}</span>
                </li>
                <li
                    v-if="ultimas.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Ninguém entrou hoje ainda.
                </li>
            </ul>
        </section>
    </div>
</template>
