<script setup lang="ts">
import { ImagePlus, LoaderCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { comprimirNoWorker } from '@/lib/galeria/comprimir-foto-no-worker';
import { executarFila } from '@/lib/galeria/fila-de-fotos';
import type { ItemDaFila, ResumoDaFila } from '@/lib/galeria/fila-de-fotos';
import { postar } from '@/lib/galeria/requisicoes';
import { encontrarRostos } from '@/lib/galeria/rostos';
import * as fotosRoutes from '@/routes/albuns/fotos';

const props = defineProps<{
    albumId: number;
    /** Há membros preparados: vale procurar rostos em cada foto enviada. */
    reconhecer: boolean;
}>();

const emit = defineEmits<{ concluido: [resumo: ResumoDaFila] }>();

const itens = ref<ItemDaFila[]>([]);
const enviando = ref(false);
const arrastando = ref(false);
const entrada = ref<HTMLInputElement | null>(null);

const concluidas = computed(
    () =>
        itens.value.filter(
            (i) => i.situacao === 'enviada' || i.situacao === 'falhou',
        ).length,
);
const falhas = computed(() =>
    itens.value.filter((i) => i.situacao === 'falhou'),
);
const progresso = computed(() =>
    itens.value.length === 0
        ? 0
        : Math.round((concluidas.value / itens.value.length) * 100),
);

function atualizar(chave: string, mudanca: Partial<ItemDaFila>): void {
    const item = itens.value.find((i) => i.chave === chave);

    if (item) {
        Object.assign(item, mudanca);
    }
}

async function enviar(blob: Blob, nome: string) {
    const dados = new FormData();
    dados.append('foto', blob, `${nome.replace(/\.[^.]*$/, '') || 'foto'}.jpg`);

    try {
        const resposta = await postar(
            fotosRoutes.store.url(props.albumId),
            dados,
        );
        const corpo = (await resposta.json().catch(() => ({}))) as {
            id?: number;
            message?: string;
        };

        return {
            ok: resposta.ok,
            status: resposta.status,
            id: corpo.id,
            erro: corpo.message,
        };
    } catch {
        return { ok: false, status: 0, erro: 'Falha de conexão.' };
    }
}

async function analisar(foto: number, imagem: Blob): Promise<number> {
    const rostos = await encontrarRostos(imagem);
    const resposta = await postar(
        fotosRoutes.rostos.url({ album: props.albumId, foto }),
        { rostos },
    );

    if (!resposta.ok) {
        throw new Error('análise recusada');
    }

    const corpo = (await resposta.json()) as { sugestoes: number };

    return corpo.sugestoes;
}

async function receber(arquivos: FileList | null): Promise<void> {
    if (!arquivos || arquivos.length === 0 || enviando.value) {
        return;
    }

    itens.value = Array.from(arquivos).map((arquivo, indice) => ({
        chave: `${indice}-${arquivo.name}`,
        arquivo,
        situacao: 'aguardando',
    }));
    enviando.value = true;

    const resumo = await executarFila(itens.value, {
        comprimir: comprimirNoWorker,
        enviar,
        analisar: props.reconhecer ? analisar : undefined,
        esperar: (ms) => new Promise((pronto) => setTimeout(pronto, ms)),
        atualizar,
    });

    enviando.value = false;

    if (entrada.value) {
        entrada.value.value = '';
    }

    emit('concluido', resumo);
}
</script>

<template>
    <section class="adm-card flex flex-col gap-3 p-5">
        <label
            class="flex cursor-pointer flex-col items-center gap-2 rounded-[10px] border border-dashed border-border px-4 py-8 text-center transition-colors hover:border-primary"
            :class="arrastando && 'border-primary bg-accent'"
            @dragover.prevent="arrastando = true"
            @dragleave.prevent="arrastando = false"
            @drop.prevent="
                arrastando = false;
                receber($event.dataTransfer?.files ?? null);
            "
        >
            <ImagePlus class="size-6 text-muted-foreground" />
            <span class="text-sm font-medium">
                Arraste as fotos ou clique para escolher
            </span>
            <span class="text-[12.5px] text-muted-foreground">
                JPG, PNG ou WebP. Elas são comprimidas aqui mesmo, antes do
                envio.
            </span>
            <input
                ref="entrada"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                multiple
                class="sr-only"
                :disabled="enviando"
                @change="receber(($event.target as HTMLInputElement).files)"
            />
        </label>

        <div v-if="itens.length > 0" class="flex flex-col gap-2">
            <div
                class="flex items-center gap-2 text-[12.5px] text-muted-foreground"
            >
                <LoaderCircle v-if="enviando" class="size-3.5 animate-spin" />
                <span>{{ concluidas }} de {{ itens.length }} fotos</span>
            </div>
            <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                <div
                    class="h-full rounded-full bg-primary transition-all"
                    :style="{ width: `${progresso}%` }"
                />
            </div>
            <ul v-if="falhas.length > 0" class="text-[12.5px] text-destructive">
                <li v-for="item in falhas" :key="item.chave">
                    {{ item.arquivo.name }}: {{ item.erro }}
                </li>
            </ul>
        </div>
    </section>
</template>
