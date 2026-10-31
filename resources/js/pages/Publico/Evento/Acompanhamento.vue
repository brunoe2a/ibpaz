<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ResumoDoEvento from '@/components/ResumoDoEvento.vue';
import type { EventoPublico } from '@/components/ResumoDoEvento.vue';
import StatusTag from '@/components/StatusTag.vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import * as inscricaoEvento from '@/routes/inscricao-evento';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{
    evento: EventoPublico;
    inscricao: {
        nome: string;
        status: string;
        status_rotulo: string;
        status_tom: string;
        valor: string | null;
        url_pagamento: string | null;
        prazo: string | null;
    };
}>();

const prazo = computed(() =>
    props.inscricao.prazo
        ? new Date(props.inscricao.prazo).toLocaleString('pt-BR', {
              dateStyle: 'short',
              timeStyle: 'short',
          })
        : null,
);

const valor = computed(() =>
    Number(props.inscricao.valor ?? 0).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    }),
);
</script>

<template>
    <Head title="Minha inscrição">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <ResumoDoEvento :evento="evento" />

    <section class="adm-card mt-6 space-y-4 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="adm-title text-base">{{ inscricao.nome }}</h2>
            <StatusTag :tone="inscricao.status_tom">
                {{ inscricao.status_rotulo }}
            </StatusTag>
        </div>

        <p
            v-if="inscricao.status === 'confirmada'"
            class="text-sm text-muted-foreground"
        >
            Sua inscrição está confirmada. Até lá!
        </p>

        <template v-else-if="inscricao.status === 'pendente'">
            <p class="text-sm text-muted-foreground">
                <template v-if="inscricao.url_pagamento">
                    Sua vaga fica reservada até {{ prazo }}. Você paga
                    {{ valor }} na página do Mercado Pago, por Pix, cartão ou
                    boleto.
                </template>
                <template v-else>
                    Sua inscrição está em análise. A secretaria da igreja avisa
                    você.
                </template>
            </p>

            <a
                v-if="inscricao.url_pagamento"
                :href="inscricao.url_pagamento"
                rel="noopener noreferrer"
                class="inline-flex w-full items-center justify-center rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
            >
                Pagar {{ valor }}
            </a>

            <p
                v-if="inscricao.url_pagamento"
                class="text-xs text-muted-foreground"
            >
                Já pagou? A confirmação chega por e-mail assim que o Mercado
                Pago avisar. Boleto pode levar até três dias úteis.
            </p>
        </template>

        <template v-else>
            <p class="text-sm text-muted-foreground">
                Esta inscrição foi cancelada e a vaga foi liberada.
            </p>
            <Link
                v-if="evento.abertas && evento.tem_vaga"
                :href="inscricaoEvento.evento.url(evento.slug)"
                class="text-sm font-medium text-primary"
            >
                Fazer uma nova inscrição
            </Link>
        </template>
    </section>
</template>
