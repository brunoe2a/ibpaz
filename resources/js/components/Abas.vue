<script setup lang="ts">
export type Aba = {
    id: string;
    rotulo: string;
    /** Número mostrado ao lado do rótulo (itens da aba). */
    contador?: number | null;
};

defineProps<{
    abas: Aba[];
    modelValue: string;
}>();

defineEmits<{ 'update:modelValue': [id: string] }>();
</script>

<template>
    <nav
        class="adm-card flex gap-1 overflow-x-auto p-1.5"
        role="tablist"
        aria-label="Seções do evento"
    >
        <button
            v-for="aba in abas"
            :key="aba.id"
            type="button"
            role="tab"
            :aria-selected="modelValue === aba.id"
            class="inline-flex shrink-0 items-center gap-1.5 rounded-[10px] px-3.5 py-2 text-[13px] font-medium transition-colors"
            :class="
                modelValue === aba.id
                    ? 'bg-primary text-primary-foreground'
                    : 'text-muted-foreground hover:bg-secondary hover:text-foreground'
            "
            @click="$emit('update:modelValue', aba.id)"
        >
            {{ aba.rotulo }}
            <span
                v-if="aba.contador !== null && aba.contador !== undefined"
                class="rounded-full px-1.5 py-0.5 font-mono text-[10px]"
                :class="
                    modelValue === aba.id
                        ? 'bg-primary-foreground/20'
                        : 'bg-secondary'
                "
            >
                {{ aba.contador }}
            </span>
        </button>
    </nav>
</template>
