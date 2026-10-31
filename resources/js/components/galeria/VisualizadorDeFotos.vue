<script setup lang="ts">
import { ChevronLeft, ChevronRight, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted } from 'vue';

/**
 * Foto em tela cheia, usada na galeria pública, no álbum e no portal. Quem chama
 * controla a foto aberta por `indice`; `null` fecha.
 */
type FotoVisivel = { id: number; grande_url: string };

const props = defineProps<{
    fotos: readonly FotoVisivel[];
    indice: number | null;
}>();

const emit = defineEmits<{ 'update:indice': [indice: number | null] }>();

const foto = computed(() =>
    props.indice === null ? null : (props.fotos[props.indice] ?? null),
);

function ir(passo: number): void {
    if (props.indice === null) {
        return;
    }

    const destino = props.indice + passo;

    if (destino >= 0 && destino < props.fotos.length) {
        emit('update:indice', destino);
    }
}

function teclado(evento: KeyboardEvent): void {
    if (props.indice === null) {
        return;
    }

    if (evento.key === 'Escape') {
        emit('update:indice', null);
    } else if (evento.key === 'ArrowLeft') {
        ir(-1);
    } else if (evento.key === 'ArrowRight') {
        ir(1);
    }
}

onMounted(() => document.addEventListener('keydown', teclado));
onBeforeUnmount(() => document.removeEventListener('keydown', teclado));
</script>

<template>
    <Teleport to="body">
        <div
            v-if="foto"
            class="fixed inset-0 z-[60] flex flex-col bg-black/90 lg:flex-row"
            role="dialog"
            aria-modal="true"
            aria-label="Foto ampliada"
            @click.self="$emit('update:indice', null)"
        >
            <div
                class="relative flex min-h-0 flex-1 items-center justify-center p-4"
                @click.self="$emit('update:indice', null)"
            >
                <div class="relative inline-flex max-h-full max-w-full">
                    <img
                        :src="foto.grande_url"
                        alt=""
                        class="max-h-[calc(100dvh-2rem)] max-w-full object-contain"
                    />
                    <slot name="sobre-imagem" :foto="foto" />
                </div>

                <button
                    v-if="indice !== null && indice > 0"
                    type="button"
                    aria-label="Foto anterior"
                    class="absolute top-1/2 left-3 grid size-10 -translate-y-1/2 place-items-center rounded-full bg-black/50 text-white transition-colors hover:bg-black/70"
                    @click="ir(-1)"
                >
                    <ChevronLeft class="size-5" />
                </button>
                <button
                    v-if="indice !== null && indice < fotos.length - 1"
                    type="button"
                    aria-label="Próxima foto"
                    class="absolute top-1/2 right-3 grid size-10 -translate-y-1/2 place-items-center rounded-full bg-black/50 text-white transition-colors hover:bg-black/70"
                    @click="ir(1)"
                >
                    <ChevronRight class="size-5" />
                </button>
                <button
                    type="button"
                    aria-label="Fechar"
                    class="absolute top-3 right-3 grid size-10 place-items-center rounded-full bg-black/50 text-white transition-colors hover:bg-black/70"
                    @click="$emit('update:indice', null)"
                >
                    <X class="size-5" />
                </button>
            </div>

            <aside
                v-if="$slots.lateral"
                class="max-h-[45dvh] w-full shrink-0 overflow-y-auto bg-card p-5 lg:max-h-none lg:w-[340px]"
            >
                <slot name="lateral" :foto="foto" />
            </aside>
        </div>
    </Teleport>
</template>
