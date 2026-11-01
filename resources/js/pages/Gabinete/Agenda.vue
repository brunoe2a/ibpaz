<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    CheckCheck,
    ChevronLeft,
    ChevronRight,
    UserX,
    X,
} from 'lucide-vue-next';
import { computed } from 'vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import type { TomStatus } from '@/components/StatusTag.vue';
import gabinete from '@/routes/gabinete';

type Agendamento = {
    id: number;
    inicio: string;
    pessoa: string;
    tipo: string;
    status: string;
    status_rotulo: string;
    categoria: string | null;
};

const props = defineProps<{
    semana: string;
    anterior: string;
    seguinte: string;
    agendamentos: Agendamento[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Gabinete', href: '/gabinete' }] },
});

const tons: Record<string, TomStatus> = {
    solicitado: 'warning',
    confirmado: 'info',
    realizado: 'success',
    cancelado: 'neutral',
    faltou: 'danger',
};

const dias = computed(() => {
    const grupos = new Map<string, Agendamento[]>();

    for (const item of props.agendamentos) {
        const dia = item.inicio.slice(0, 10);
        grupos.set(dia, [...(grupos.get(dia) ?? []), item]);
    }

    return [...grupos.entries()];
});

function nomeDoDia(dia: string): string {
    return new Date(`${dia}T12:00:00`).toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: '2-digit',
        month: '2-digit',
    });
}

function mudar(id: number, status: string): void {
    router.post(
        gabinete.agendamentos.status.url(id),
        { status },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Gabinete" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Minha agenda"
            eyebrow="Gabinete"
            description="Só você vê esta agenda com o assunto."
        >
            <template #actions>
                <Link
                    :href="gabinete.agenda.url({ query: { semana: anterior } })"
                    class="rounded-[10px] border border-border p-2"
                    aria-label="Semana anterior"
                >
                    <ChevronLeft class="size-4" />
                </Link>
                <Link
                    :href="gabinete.agenda.url({ query: { semana: seguinte } })"
                    class="rounded-[10px] border border-border p-2"
                    aria-label="Semana seguinte"
                >
                    <ChevronRight class="size-4" />
                </Link>
            </template>
        </PageHero>

        <p
            v-if="dias.length === 0"
            class="adm-card p-5 text-sm text-muted-foreground"
        >
            Nenhum horário nesta semana.
        </p>

        <section
            v-for="[dia, itens] in dias"
            :key="dia"
            class="adm-card flex flex-col gap-2 p-5"
        >
            <p class="adm-eyebrow">{{ nomeDoDia(dia) }}</p>
            <div
                v-for="item in itens"
                :key="item.id"
                class="flex items-center gap-3 border-t border-border pt-2 first-of-type:border-0"
            >
                <span class="w-12 font-mono text-sm">
                    {{ item.inicio.slice(11, 16) }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium">
                        {{ item.pessoa }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ item.tipo }}
                        <template v-if="item.categoria">
                            · {{ item.categoria }}
                        </template>
                    </p>
                </div>
                <StatusTag :tone="tons[item.status] ?? 'neutral'">
                    {{ item.status_rotulo }}
                </StatusTag>
                <MenuDeAcoes
                    v-if="['solicitado', 'confirmado'].includes(item.status)"
                >
                    <ItemDeAcao
                        v-if="item.status === 'solicitado'"
                        :icone="CalendarCheck"
                        rotulo="Confirmar"
                        @click="mudar(item.id, 'confirmado')"
                    />
                    <ItemDeAcao
                        :icone="CheckCheck"
                        rotulo="Marcar como realizado"
                        @click="mudar(item.id, 'realizado')"
                    />
                    <ItemDeAcao
                        :icone="UserX"
                        rotulo="A pessoa faltou"
                        @click="mudar(item.id, 'faltou')"
                    />
                    <ItemDeAcao
                        :icone="X"
                        rotulo="Cancelar"
                        @click="mudar(item.id, 'cancelado')"
                    />
                </MenuDeAcoes>
            </div>
        </section>
    </div>
</template>
