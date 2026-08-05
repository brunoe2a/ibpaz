<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Formato de link que o `paginate()` do Laravel devolve. */
export type LinkPaginacao = {
    url: string | null;
    label: string;
    active: boolean;
};

const props = defineProps<{
    links: LinkPaginacao[];
    de: number | null;
    ate: number | null;
    total: number;
}>();

/**
 * O Laravel manda "&laquo; Previous" / "Next &raquo;" em ingles e com entidade
 * HTML. Aqui viram setas, para nao vazar ingles numa tela pt-BR.
 */
function rotulo(label: string): string {
    if (label.includes('Previous')) {
        return '‹';
    }

    if (label.includes('Next')) {
        return '›';
    }

    return label;
}

const temPaginas = computed(() => props.links.length > 3);
</script>

<template>
    <div
        v-if="total > 0"
        class="flex flex-col items-center justify-between gap-3 border-t border-[color:var(--border-soft)] px-4 py-3 sm:flex-row"
    >
        <p
            class="font-mono text-[11px] tracking-[0.08em] text-muted-foreground uppercase"
        >
            {{ de ?? 0 }}–{{ ate ?? 0 }} de {{ total }}
        </p>

        <nav v-if="temPaginas" class="flex flex-wrap items-center gap-1">
            <template v-for="(link, i) in links" :key="i">
                <span
                    v-if="link.url === null"
                    class="cursor-not-allowed rounded-md px-2.5 py-1.5 text-[13px] text-muted-foreground/50"
                    v-text="rotulo(link.label)"
                />
                <Link
                    v-else
                    :href="link.url"
                    preserve-scroll
                    preserve-state
                    class="rounded-md px-2.5 py-1.5 text-[13px] transition-colors"
                    :class="
                        link.active
                            ? 'bg-primary font-semibold text-primary-foreground'
                            : 'text-muted-foreground hover:bg-secondary hover:text-foreground'
                    "
                >
                    {{ rotulo(link.label) }}
                </Link>
            </template>
        </nav>
    </div>
</template>
