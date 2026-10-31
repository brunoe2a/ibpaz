<script setup lang="ts">
import { CalendarDays, MapPin, Ticket } from 'lucide-vue-next';
import { computed } from 'vue';
import { formatarData } from '@/lib/mascaras';

export type EventoPublico = {
    slug: string;
    nome: string;
    descricao: string | null;
    local: string | null;
    congregacao_nome: string | null;
    data_inicio: string;
    data_fim: string;
    valor_inscricao: string;
    gratuito: boolean;
    so_membros: boolean;
    abertas: boolean;
    tem_vaga: boolean;
};

const props = defineProps<{ evento: EventoPublico }>();

const datas = computed(() =>
    props.evento.data_inicio === props.evento.data_fim
        ? formatarData(props.evento.data_inicio)
        : `${formatarData(props.evento.data_inicio)} a ${formatarData(props.evento.data_fim)}`,
);

const valor = computed(() =>
    props.evento.gratuito
        ? 'Gratuito'
        : Number(props.evento.valor_inscricao).toLocaleString('pt-BR', {
              style: 'currency',
              currency: 'BRL',
          }),
);
</script>

<template>
    <header>
        <p class="adm-eyebrow">
            {{ evento.congregacao_nome ?? 'Igreja Batista da Paz' }}
        </p>
        <h1 class="adm-title">{{ evento.nome }}</h1>

        <ul
            class="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-sm text-muted-foreground"
        >
            <li class="inline-flex items-center gap-1.5">
                <CalendarDays class="size-4" />
                {{ datas }}
            </li>
            <li v-if="evento.local" class="inline-flex items-center gap-1.5">
                <MapPin class="size-4" />
                {{ evento.local }}
            </li>
            <li class="inline-flex items-center gap-1.5">
                <Ticket class="size-4" />
                {{ valor }}
            </li>
        </ul>

        <p
            v-if="evento.descricao"
            class="mt-4 text-sm whitespace-pre-line text-muted-foreground"
        >
            {{ evento.descricao }}
        </p>
    </header>
</template>
