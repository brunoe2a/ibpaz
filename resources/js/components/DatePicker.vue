<script setup lang="ts">
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { usePainelFlutuante } from '@/composables/usePainelFlutuante';

const props = withDefaults(
    defineProps<{
        modelValue: string | null | undefined;
        placeholder?: string;
        error?: boolean;
    }>(),
    {
        placeholder: 'Selecione a data',
        error: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', v: string): void;
}>();

const isOpen = ref(false);
const view = ref<'days' | 'months' | 'years'>('days');
const rootRef = ref<HTMLElement | null>(null);
const painelRef = ref<HTMLElement | null>(null);

const { estilo: estiloDoPainel, atualizar: atualizarPosicao } =
    usePainelFlutuante(isOpen, rootRef, painelRef, {
        alturaEstimada: 400,
        alturaMinima: 240,
        largura: 280,
    });

const normalize = (v: unknown): string => (v ? v.toString().split('T')[0] : '');

const parseInitial = (): { y: number; m: number } => {
    const v = normalize(props.modelValue);

    if (v) {
        const [y, m] = v.split('-').map(Number);

        if (y && m) {
            return { y, m: m - 1 };
        }
    }

    const now = new Date();

    return { y: now.getFullYear(), m: now.getMonth() };
};

const viewYear = ref(parseInitial().y);
const viewMonth = ref(parseInitial().m);

watch(
    () => props.modelValue,
    (v) => {
        const s = normalize(v);

        if (s) {
            const [y, m] = s.split('-').map(Number);

            if (y && m) {
                viewYear.value = y;
                viewMonth.value = m - 1;
            }
        }
    },
);

watch(isOpen, (open) => {
    if (open) {
        view.value = 'days';
        atualizarPosicao();
    }
});

// Mês de seis semanas e as telas de mês e ano mudam a altura do painel.
watch([isOpen, view, viewMonth, viewYear], () => {
    if (isOpen.value) {
        nextTick(atualizarPosicao);
    }
});

const monthNames = [
    'Jan',
    'Fev',
    'Mar',
    'Abr',
    'Mai',
    'Jun',
    'Jul',
    'Ago',
    'Set',
    'Out',
    'Nov',
    'Dez',
];
const monthNamesFull = [
    'janeiro',
    'fevereiro',
    'março',
    'abril',
    'maio',
    'junho',
    'julho',
    'agosto',
    'setembro',
    'outubro',
    'novembro',
    'dezembro',
];
const weekDays = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];

const headerTitle = computed(() => {
    if (view.value === 'days') {
        return `${monthNamesFull[viewMonth.value]} de ${viewYear.value}`;
    }

    if (view.value === 'months') {
        return `${viewYear.value}`;
    }

    const start = Math.floor(viewYear.value / 12) * 12;

    return `${start} – ${start + 11}`;
});

const dayCells = computed(() => {
    const firstDay = new Date(viewYear.value, viewMonth.value, 1).getDay();
    const daysInMonth = new Date(
        viewYear.value,
        viewMonth.value + 1,
        0,
    ).getDate();
    const cells: Array<{
        day: number | null;
        selected?: boolean;
        today?: boolean;
    }> = [];

    for (let i = 0; i < firstDay; i++) {
        cells.push({ day: null });
    }

    const now = new Date();
    const todayY = now.getFullYear();
    const todayM = now.getMonth();
    const todayD = now.getDate();
    const [selY, selM, selD] = normalize(props.modelValue)
        .split('-')
        .map(Number);

    for (let d = 1; d <= daysInMonth; d++) {
        cells.push({
            day: d,
            selected:
                selY === viewYear.value &&
                selM - 1 === viewMonth.value &&
                selD === d,
            today:
                todayY === viewYear.value &&
                todayM === viewMonth.value &&
                todayD === d,
        });
    }

    while (cells.length % 7 !== 0) {
        cells.push({ day: null });
    }

    return cells;
});

const yearGrid = computed(() => {
    const start = Math.floor(viewYear.value / 12) * 12;

    return Array.from({ length: 12 }, (_, i) => start + i);
});

const onTitleClick = () => {
    if (view.value === 'days') {
        view.value = 'months';
    } else if (view.value === 'months') {
        view.value = 'years';
    }
};

const goPrev = () => {
    if (view.value === 'days') {
        if (viewMonth.value === 0) {
            viewMonth.value = 11;
            viewYear.value--;
        } else {
            viewMonth.value--;
        }
    } else if (view.value === 'months') {
        viewYear.value--;
    } else {
        viewYear.value -= 12;
    }
};

const goNext = () => {
    if (view.value === 'days') {
        if (viewMonth.value === 11) {
            viewMonth.value = 0;
            viewYear.value++;
        } else {
            viewMonth.value++;
        }
    } else if (view.value === 'months') {
        viewYear.value++;
    } else {
        viewYear.value += 12;
    }
};

const selectDay = (d: number) => {
    const mm = String(viewMonth.value + 1).padStart(2, '0');
    const dd = String(d).padStart(2, '0');
    emit('update:modelValue', `${viewYear.value}-${mm}-${dd}`);
    isOpen.value = false;
};

const selectMonth = (idx: number) => {
    viewMonth.value = idx;
    view.value = 'days';
};

const selectYear = (y: number) => {
    viewYear.value = y;
    view.value = 'months';
};

const goToday = () => {
    const now = new Date();
    viewYear.value = now.getFullYear();
    viewMonth.value = now.getMonth();
    view.value = 'days';
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    const dd = String(now.getDate()).padStart(2, '0');
    emit('update:modelValue', `${now.getFullYear()}-${mm}-${dd}`);
    isOpen.value = false;
};

const formatDisplay = (val: string) => {
    const s = normalize(val);

    if (!s) {
        return '';
    }

    const [y, m, d] = s.split('-');

    if (!y || !m || !d) {
        return val;
    }

    return `${d}/${m}/${y}`;
};

const handleClickOutside = (e: MouseEvent) => {
    const alvo = e.target as Node;

    // O painel vive fora do root (teleport), por isso os dois precisam ser checados.
    if (rootRef.value?.contains(alvo) || painelRef.value?.contains(alvo)) {
        return;
    }

    isOpen.value = false;
};

onMounted(() => document.addEventListener('mousedown', handleClickOutside));
onUnmounted(() =>
    document.removeEventListener('mousedown', handleClickOutside),
);
</script>

<template>
    <div ref="rootRef" class="relative">
        <button
            type="button"
            class="flex w-full items-center justify-between rounded-[10px] border border-border bg-card px-[13px] py-[9px] text-sm transition-colors outline-none focus:border-ring focus:ring-2 focus:ring-ring/20"
            :class="[
                !modelValue && 'text-muted-foreground',
                error && 'border-destructive ring-2 ring-destructive/20',
            ]"
            @click="isOpen = !isOpen"
        >
            <span :class="modelValue ? 'text-foreground' : ''">
                {{ modelValue ? formatDisplay(modelValue) : placeholder }}
            </span>
            <CalendarDays class="size-4 shrink-0 text-muted-foreground" />
        </button>

        <!-- Teleportado: o Modal e os cards com overflow-hidden cortariam o calendário. -->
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
                    v-if="isOpen"
                    ref="painelRef"
                    :style="estiloDoPainel"
                    class="adm-card fixed z-[100] overflow-y-auto p-3 shadow-lg"
                >
                    <!-- Cabeçalho -->
                    <div class="mb-2 flex items-center justify-between">
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-lg text-muted-foreground transition hover:bg-secondary"
                            @click="goPrev"
                        >
                            <ChevronLeft class="size-4" />
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-sm font-semibold transition first-letter:uppercase hover:bg-secondary"
                            @click="onTitleClick"
                        >
                            {{ headerTitle }}
                        </button>
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-lg text-muted-foreground transition hover:bg-secondary"
                            @click="goNext"
                        >
                            <ChevronRight class="size-4" />
                        </button>
                    </div>

                    <!-- Dias -->
                    <div v-if="view === 'days'">
                        <div class="mb-1 grid grid-cols-7 gap-1">
                            <div
                                v-for="(d, i) in weekDays"
                                :key="i"
                                class="py-1 text-center text-[10px] font-bold text-muted-foreground uppercase"
                            >
                                {{ d }}
                            </div>
                        </div>
                        <div class="grid grid-cols-7 gap-1">
                            <button
                                v-for="(cell, i) in dayCells"
                                :key="i"
                                type="button"
                                :disabled="!cell.day"
                                :class="[
                                    'aspect-square rounded-lg text-sm transition',
                                    cell.day
                                        ? 'hover:bg-secondary'
                                        : 'invisible',
                                    cell.selected &&
                                        'bg-primary font-semibold text-primary-foreground hover:bg-primary',
                                    !cell.selected &&
                                        cell.today &&
                                        'bg-secondary font-semibold text-foreground',
                                ]"
                                @click="cell.day && selectDay(cell.day)"
                            >
                                {{ cell.day }}
                            </button>
                        </div>
                    </div>

                    <!-- Meses -->
                    <div
                        v-else-if="view === 'months'"
                        class="grid grid-cols-3 gap-2"
                    >
                        <button
                            v-for="(m, idx) in monthNames"
                            :key="idx"
                            type="button"
                            :class="[
                                'rounded-lg py-2 text-sm transition hover:bg-secondary',
                                idx === viewMonth &&
                                    'bg-primary font-semibold text-primary-foreground hover:bg-primary',
                            ]"
                            @click="selectMonth(idx)"
                        >
                            {{ m }}
                        </button>
                    </div>

                    <!-- Anos -->
                    <div v-else class="grid grid-cols-3 gap-2">
                        <button
                            v-for="y in yearGrid"
                            :key="y"
                            type="button"
                            :class="[
                                'rounded-lg py-2 text-sm transition hover:bg-secondary',
                                y === viewYear &&
                                    'bg-primary font-semibold text-primary-foreground hover:bg-primary',
                            ]"
                            @click="selectYear(y)"
                        >
                            {{ y }}
                        </button>
                    </div>

                    <!-- Hoje -->
                    <div
                        class="mt-3 flex justify-center border-t border-[color:var(--border-soft)] pt-2"
                    >
                        <button
                            type="button"
                            class="text-xs font-medium text-primary hover:underline"
                            @click="goToday"
                        >
                            Hoje
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
