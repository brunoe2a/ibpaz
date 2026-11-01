<script setup lang="ts">
import {
    File as IconeArquivo,
    ImagePlus,
    Paperclip,
    Upload,
} from 'lucide-vue-next';
import { computed, ref, useTemplateRef } from 'vue';

/**
 * Campo único de envio de arquivo. O `<input>` nativo fica escondido e recebe
 * os atributos (`accept`, `multiple`, `disabled`, `@change`), então quem usa
 * continua lendo `evento.target.files`, venha do clique ou do arraste.
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        texto?: string;
        dica?: string;
        /** Só o botão, para colunas estreitas como a da foto da ficha. */
        compacto?: boolean;
        /** Arquivos já escolhidos. Sem a prop, nada é listado (ex.: foto com prévia). */
        selecionados?: File | File[] | null;
    }>(),
    { texto: 'Escolher arquivo' },
);

const entrada = useTemplateRef<HTMLInputElement>('entrada');
const arrastando = ref(false);

const nomes = computed(() =>
    [props.selecionados ?? []].flat().map((arquivo) => arquivo.name),
);

const ehImagem = computed(() =>
    String(entrada.value?.accept ?? '').startsWith('image/'),
);

function soltar(evento: DragEvent): void {
    arrastando.value = false;

    const input = entrada.value;
    const arquivos = evento.dataTransfer?.files;

    if (!input || input.disabled || !arquivos?.length) {
        return;
    }

    if (input.multiple || arquivos.length === 1) {
        input.files = arquivos;
    } else {
        const transferencia = new DataTransfer();
        transferencia.items.add(arquivos[0]);
        input.files = transferencia.files;
    }

    input.dispatchEvent(new Event('change', { bubbles: true }));
}

// Sem zerar, escolher de novo o arquivo removido não dispara `change`.
function limparValor(): void {
    if (entrada.value) {
        entrada.value.value = '';
    }
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <label
            class="group relative flex cursor-pointer items-center transition-colors has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-50 has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/20"
            :class="[
                compacto
                    ? 'justify-center gap-2 rounded-[10px] border border-border bg-card px-3 py-2 text-[13px] font-medium hover:bg-secondary'
                    : 'gap-3 rounded-[10px] border border-dashed border-border bg-card px-4 py-3.5 hover:border-primary',
                arrastando && 'border-primary bg-accent',
            ]"
            @dragover.prevent="arrastando = true"
            @dragleave.prevent="arrastando = false"
            @drop.prevent="soltar"
        >
            <template v-if="compacto">
                <Upload class="size-4 shrink-0 text-muted-foreground" />
                {{ texto }}
            </template>
            <template v-else>
                <span
                    class="grid size-9 shrink-0 place-items-center rounded-[9px] bg-accent text-primary"
                >
                    <ImagePlus v-if="ehImagem" class="size-[18px]" />
                    <Paperclip v-else class="size-[18px]" />
                </span>
                <span class="flex min-w-0 flex-col">
                    <span class="text-sm font-medium">
                        {{ texto }}
                        <span class="font-normal text-muted-foreground">
                            ou arraste aqui
                        </span>
                    </span>
                    <span v-if="dica" class="text-[12px] text-muted-foreground">
                        {{ dica }}
                    </span>
                </span>
            </template>
            <input
                ref="entrada"
                type="file"
                class="sr-only"
                v-bind="$attrs"
                @click="limparValor"
            />
        </label>

        <ul v-if="nomes.length > 0" class="flex flex-col gap-1">
            <li
                v-for="nome in nomes"
                :key="nome"
                class="flex items-center gap-2 text-[12.5px] text-muted-foreground"
            >
                <IconeArquivo class="size-3.5 shrink-0" />
                <span class="truncate">{{ nome }}</span>
            </li>
        </ul>
    </div>
</template>
