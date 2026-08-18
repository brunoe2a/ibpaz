<script setup lang="ts">
import { Check, ChevronDown, Plus, Search } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';

interface Option {
    value: string;
    label: string;
}

const props = withDefaults(
    defineProps<{
        modelValue: string;
        options: Option[];
        placeholder?: string;
        allowEmpty?: boolean;
        emptyLabel?: string;
        createRoute?: string;
        createLabel?: string;
        /**
         * Campo de busca no topo do painel.
         *
         * Sem valor explícito, a busca aparece sozinha quando a lista passa de
         * `LIMITE_BUSCA` opções: lista curta não ganha uma caixa de pesquisa
         * inútil, e lista longa não fica sem. Passar `true`/`false` força o
         * comportamento e ignora a contagem.
         */
        searchable?: boolean;
        disabled?: boolean;
    }>(),
    // `searchable: undefined` e obrigatorio, nao decorativo: prop declarada como
    // boolean e omitida pelo pai vira `false` no Vue (boolean casting), e nao
    // `undefined`. Sem este default explicito o `??` abaixo nunca dispara e a
    // busca some de todos os selects.
    { searchable: undefined, disabled: false },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const open = ref(false);
const search = ref('');
const rootRef = ref<HTMLElement | null>(null);
const panelRef = ref<HTMLElement | null>(null);
const searchRef = ref<HTMLInputElement | null>(null);
const panelStyle = ref<Record<string, string>>({});

const GAP = 6;
const ALTURA_ESTIMADA = 280;
const ALTURA_MINIMA = 180;

// Acima disto a lista deixa de ser varrível de olho e passa a pedir busca.
const LIMITE_BUSCA = 6;

const mostrarBusca = computed(
    () => props.searchable ?? props.options.length > LIMITE_BUSCA,
);

const selectedLabel = computed(
    () => props.options.find((o) => o.value === props.modelValue)?.label || '',
);

const filteredOptions = computed(() => {
    if (!search.value.trim()) {
        return props.options;
    }

    const q = search.value.toLowerCase();

    return props.options.filter((o) => o.label.toLowerCase().includes(q));
});

// O painel é teleportado para o body: containers com overflow-hidden (ex.: Modal)
// recortariam um dropdown absoluto. Aqui posicionamos manualmente sobre o trigger.
const atualizarPosicao = () => {
    if (!rootRef.value) {
        return;
    }

    const r = rootRef.value.getBoundingClientRect();
    const altura = panelRef.value?.offsetHeight || ALTURA_ESTIMADA;
    const espacoAbaixo = window.innerHeight - r.bottom - GAP;
    const espacoAcima = r.top - GAP;
    const abrirParaCima = espacoAbaixo < altura && espacoAcima > espacoAbaixo;

    panelStyle.value = {
        left: `${r.left}px`,
        width: `${r.width}px`,
        maxHeight: `${Math.max(ALTURA_MINIMA, abrirParaCima ? espacoAcima : espacoAbaixo)}px`,
        ...(abrirParaCima
            ? { bottom: `${window.innerHeight - r.top + GAP}px` }
            : { top: `${r.bottom + GAP}px` }),
    };
};

const toggle = () => {
    if (props.disabled) {
        return;
    }

    if (open.value) {
        close();
    } else {
        open.value = true;
        search.value = '';
        atualizarPosicao();
        nextTick(() => {
            atualizarPosicao();
            searchRef.value?.focus();
        });
    }
};

const close = () => {
    open.value = false;
    search.value = '';
};

const select = (value: string) => {
    emit('update:modelValue', value);
    close();
};

const selectFirst = () => {
    if (filteredOptions.value.length > 0) {
        select(filteredOptions.value[0].value);
    }
};

const handleClickOutside = (e: MouseEvent) => {
    const alvo = e.target as Node;

    // O painel vive fora do root (teleport), por isso os dois precisam ser checados.
    if (rootRef.value?.contains(alvo) || panelRef.value?.contains(alvo)) {
        return;
    }

    close();
};

const handleReposicionar = () => {
    if (open.value) {
        atualizarPosicao();
    }
};

onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
    window.addEventListener('scroll', handleReposicionar, true);
    window.addEventListener('resize', handleReposicionar);
});

onUnmounted(() => {
    document.removeEventListener('mousedown', handleClickOutside);
    window.removeEventListener('scroll', handleReposicionar, true);
    window.removeEventListener('resize', handleReposicionar);
});
</script>

<template>
    <div ref="rootRef" class="relative">
        <!-- Trigger -->
        <button
            type="button"
            :disabled="disabled"
            class="flex w-full items-center justify-between rounded-[10px] border border-border bg-card px-[13px] py-[9px] text-sm transition-colors outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 disabled:cursor-not-allowed disabled:opacity-60"
            @click="toggle"
        >
            <span v-if="selectedLabel" class="truncate text-foreground">{{ selectedLabel }}</span>
            <span v-else class="truncate text-muted-foreground">{{ placeholder ?? 'Selecione...' }}</span>
            <ChevronDown
                class="ml-2 size-4 shrink-0 text-muted-foreground transition-transform duration-150"
                :class="open ? 'rotate-180' : ''"
            />
        </button>

        <!-- Dropdown (teleportado para escapar de containers com overflow-hidden) -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition ease-out duration-150"
                enter-from-class="opacity-0 translate-y-1"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition ease-in duration-100"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 translate-y-1"
            >
                <div
                    v-if="open"
                    ref="panelRef"
                    :style="panelStyle"
                    class="adm-card fixed z-[100] flex flex-col overflow-hidden p-0 shadow-lg"
                >
                    <!-- Busca -->
                    <div
                        v-if="mostrarBusca"
                        class="shrink-0 border-b border-[color:var(--border-soft)] p-2"
                    >
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                            />
                            <input
                                ref="searchRef"
                                v-model="search"
                                type="text"
                                placeholder="Pesquisar..."
                                class="w-full rounded-md border border-border bg-card py-1.5 pr-3 pl-8 text-sm text-foreground outline-none transition-colors placeholder:text-muted-foreground/70 focus:border-ring focus:ring-2 focus:ring-ring/20"
                                @keydown.escape="close"
                                @keydown.enter.prevent="selectFirst"
                            />
                        </div>
                    </div>

                    <!-- Lista -->
                    <ul class="min-h-0 flex-1 overflow-y-auto p-1" role="listbox">
                        <li
                            v-if="allowEmpty"
                            class="cursor-pointer rounded-md px-3 py-2 text-sm transition-colors"
                            :class="
                                modelValue === ''
                                    ? 'bg-accent font-medium text-primary'
                                    : 'text-muted-foreground hover:bg-secondary hover:text-foreground'
                            "
                            @click="select('')"
                        >
                            {{ emptyLabel || 'Nenhum' }}
                        </li>

                        <li
                            v-for="option in filteredOptions"
                            :key="option.value"
                            class="flex cursor-pointer items-center justify-between gap-2 rounded-md px-3 py-2 text-sm transition-colors"
                            :class="
                                modelValue === option.value
                                    ? 'bg-accent font-semibold text-primary'
                                    : 'text-foreground hover:bg-secondary'
                            "
                            role="option"
                        >
                            <button
                                type="button"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left"
                                @click="select(option.value)"
                            >
                                <slot name="option-prefix" :option="option" />
                                <span class="truncate">{{ option.label }}</span>
                            </button>
                            <Check
                                v-if="modelValue === option.value"
                                class="size-3.5 shrink-0 text-primary"
                            />
                        </li>

                        <!-- Vazio -->
                        <li
                            v-if="filteredOptions.length === 0"
                            class="select-none px-3 py-5 text-center text-sm text-muted-foreground"
                        >
                            <Search
                                v-if="mostrarBusca"
                                class="mx-auto mb-1.5 size-5 text-muted-foreground/50"
                            />
                            <p class="mb-2">
                                {{
                                    mostrarBusca
                                        ? 'Nenhum resultado encontrado'
                                        : 'Nenhuma opção disponível'
                                }}
                            </p>
                            <a
                                v-if="createRoute"
                                :href="createRoute"
                                target="_blank"
                                class="inline-flex items-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground transition-opacity hover:opacity-90"
                                @click.stop
                            >
                                <Plus class="size-3.5" />
                                {{ createLabel || 'Cadastrar novo' }}
                            </a>
                        </li>
                    </ul>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
