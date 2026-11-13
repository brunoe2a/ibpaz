<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-vue-next';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';

export type ItemDeLista = { titulo: string; texto: string };

/**
 * Lista editável de {título, texto}: adicionar, remover e reordenar.
 * Usada nos valores da igreja e nas notas da programação.
 */
const props = withDefaults(
    defineProps<{
        modelValue: ItemDeLista[];
        /** Erros do formulário, com chaves como `valores.0.titulo`. */
        erros?: Record<string, string>;
        /** Prefixo das chaves de erro (`valores`, `notas`). */
        prefixo: string;
        max?: number;
        rotuloAdicionar?: string;
        vazio?: string;
    }>(),
    {
        erros: () => ({}),
        max: 12,
        rotuloAdicionar: 'Adicionar item',
        vazio: 'Nenhum item cadastrado.',
    },
);

const emit = defineEmits<{ 'update:modelValue': [itens: ItemDeLista[]] }>();

function atualizar(indice: number, campo: keyof ItemDeLista, valor: string) {
    emit(
        'update:modelValue',
        props.modelValue.map((item, i) =>
            i === indice ? { ...item, [campo]: valor } : item,
        ),
    );
}

function adicionar(): void {
    if (props.modelValue.length >= props.max) {
        return;
    }

    emit('update:modelValue', [...props.modelValue, { titulo: '', texto: '' }]);
}

function remover(indice: number): void {
    emit(
        'update:modelValue',
        props.modelValue.filter((_, i) => i !== indice),
    );
}

function mover(indice: number, passo: -1 | 1): void {
    const destino = indice + passo;

    if (destino < 0 || destino >= props.modelValue.length) {
        return;
    }

    const copia = [...props.modelValue];
    [copia[indice], copia[destino]] = [copia[destino], copia[indice]];
    emit('update:modelValue', copia);
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <p
            v-if="modelValue.length === 0"
            class="text-[13px] text-muted-foreground"
        >
            {{ vazio }}
        </p>

        <div
            v-for="(item, indice) in modelValue"
            :key="indice"
            class="flex flex-col gap-3 rounded-[10px] border border-border p-3.5"
        >
            <CampoTexto
                :model-value="item.titulo"
                label="Título"
                :error="erros[`${prefixo}.${indice}.titulo`]"
                @update:model-value="atualizar(indice, 'titulo', $event)"
            />
            <CampoArea
                :model-value="item.texto"
                label="Texto"
                :linhas="2"
                :error="erros[`${prefixo}.${indice}.texto`]"
                @update:model-value="atualizar(indice, 'texto', $event)"
            />
            <div class="flex items-center justify-end gap-1">
                <button
                    type="button"
                    class="rounded-lg p-2 text-muted-foreground hover:bg-secondary hover:text-primary disabled:opacity-40"
                    aria-label="Subir"
                    :disabled="indice === 0"
                    @click="mover(indice, -1)"
                >
                    <ArrowUp class="size-4" />
                </button>
                <button
                    type="button"
                    class="rounded-lg p-2 text-muted-foreground hover:bg-secondary hover:text-primary disabled:opacity-40"
                    aria-label="Descer"
                    :disabled="indice === modelValue.length - 1"
                    @click="mover(indice, 1)"
                >
                    <ArrowDown class="size-4" />
                </button>
                <button
                    type="button"
                    class="rounded-lg p-2 text-muted-foreground hover:bg-secondary hover:text-destructive"
                    aria-label="Remover"
                    @click="remover(indice)"
                >
                    <Trash2 class="size-4" />
                </button>
            </div>
        </div>

        <div>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3.5 py-2 text-[13px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground disabled:opacity-50"
                :disabled="modelValue.length >= max"
                @click="adicionar"
            >
                <Plus class="size-4" />
                {{ rotuloAdicionar }}
            </button>
            <span
                v-if="modelValue.length >= max"
                class="ml-3 text-[12px] text-muted-foreground"
            >
                Limite de {{ max }} itens.
            </span>
        </div>
    </div>
</template>
