<script setup lang="ts">
import { X } from 'lucide-vue-next';
import { onBeforeUnmount, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title?: string;
        eyebrow?: string;
        maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl';
    }>(),
    { maxWidth: 'md' },
);

const emit = defineEmits<{ (e: 'close'): void }>();

const widthClass: Record<string, string> = {
    sm: 'max-w-sm',
    md: 'max-w-md',
    lg: 'max-w-lg',
    xl: 'max-w-xl',
    '2xl': 'max-w-2xl',
};

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        emit('close');
    }
}

watch(
    () => props.open,
    (v) => {
        if (typeof document === 'undefined') {
            return;
        }

        document.body.style.overflow = v ? 'hidden' : '';

        if (v) {
            document.addEventListener('keydown', onKey);
        } else {
            document.removeEventListener('keydown', onKey);
        }
    },
);

onBeforeUnmount(() => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
        document.removeEventListener('keydown', onKey);
    }
});
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-200"
        leave-active-class="transition-opacity duration-150"
        enter-from-class="opacity-0"
        leave-to-class="opacity-0"
    >
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-foreground/40 p-4 backdrop-blur-sm"
            @click.self="emit('close')"
        >
            <Transition
                enter-active-class="transition duration-200 ease-out"
                leave-active-class="transition duration-150 ease-in"
                enter-from-class="opacity-0 scale-95"
                leave-to-class="opacity-0 scale-95"
                appear
            >
                <div
                    v-if="open"
                    :class="[
                        'adm-card flex max-h-[calc(100dvh-2rem)] w-full flex-col overflow-hidden p-6 shadow-lg',
                        widthClass[maxWidth],
                    ]"
                    role="dialog"
                    aria-modal="true"
                >
                    <div
                        class="mb-5 flex shrink-0 items-start justify-between gap-4"
                    >
                        <div class="flex flex-col gap-0.5">
                            <span v-if="eyebrow" class="adm-eyebrow">{{
                                eyebrow
                            }}</span>
                            <h2 v-if="title" class="adm-title text-lg">
                                {{ title }}
                            </h2>
                        </div>
                        <button
                            type="button"
                            aria-label="Fechar"
                            class="grid size-8 shrink-0 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                            @click="emit('close')"
                        >
                            <X class="size-4" />
                        </button>
                    </div>

                    <!--
                        Formulário longo rola por dentro, com título e botões
                        sempre à vista. O `-m-1 p-1` dá folga para o anel de
                        foco dos campos, que o `overflow` cortaria nas bordas.
                    -->
                    <div class="-m-1 min-h-0 flex-1 overflow-y-auto p-1">
                        <slot />
                    </div>

                    <div
                        v-if="$slots.footer"
                        class="mt-6 flex shrink-0 justify-end gap-3"
                    >
                        <slot name="footer" />
                    </div>
                </div>
            </Transition>
        </div>
    </Transition>
</template>
