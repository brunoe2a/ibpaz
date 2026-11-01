<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Abas from '@/components/Abas.vue';
import type { Aba } from '@/components/Abas.vue';
import PagamentoComCartao from '@/components/pagamento/PagamentoComCartao.vue';
import PagamentoComPix from '@/components/pagamento/PagamentoComPix.vue';
import ResumoDoEvento from '@/components/ResumoDoEvento.vue';
import type { EventoPublico } from '@/components/ResumoDoEvento.vue';
import StatusTag from '@/components/StatusTag.vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import * as inscricaoEvento from '@/routes/inscricao-evento';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{
    evento: EventoPublico;
    token: string;
    inscricao: {
        nome: string;
        status: string;
        status_rotulo: string;
        status_tom: string;
        valor: string;
        pode_pagar: boolean;
        prazo: string | null;
        pix: { copia_e_cola: string; qr_base64: string } | null;
    };
    credencial_qr: string | null;
    chave_publica: string | null;
    ambiente_de_teste: boolean;
}>();

const abaAtual = ref('pix');
const urlDePagamento = computed(() => inscricaoEvento.pagar.url(props.token));

const abas = computed<Aba[]>(() => [
    { id: 'pix', rotulo: 'Pix' },
    ...(props.chave_publica ? [{ id: 'cartao', rotulo: 'Cartão' }] : []),
]);

const prazo = computed(() =>
    props.inscricao.prazo
        ? new Date(props.inscricao.prazo).toLocaleString('pt-BR', {
              dateStyle: 'short',
              timeStyle: 'short',
          })
        : null,
);

const valor = computed(() =>
    Number(props.inscricao.valor).toLocaleString('pt-BR', {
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

        <template v-if="inscricao.status === 'confirmada'">
            <p class="text-sm text-muted-foreground">
                Sua inscrição está confirmada. Apresente este QR Code na entrada
                do evento. Ele também foi para o seu e-mail.
            </p>

            <img
                v-if="credencial_qr"
                :src="credencial_qr"
                alt="QR Code da credencial"
                class="mx-auto size-64 rounded-[10px] bg-white p-2"
            />
        </template>

        <template v-else-if="inscricao.pode_pagar">
            <p class="text-sm text-muted-foreground">
                Sua vaga fica reservada até {{ prazo }}. Pague {{ valor }} aqui
                mesmo, com Pix ou cartão.
            </p>

            <p
                v-if="ambiente_de_teste"
                class="rounded-[10px] bg-warning-soft px-3 py-2 text-xs font-medium text-warning-soft-foreground"
            >
                Ambiente de teste: nenhum pagamento feito aqui é real.
            </p>

            <Abas v-model="abaAtual" :abas="abas" />

            <PagamentoComPix
                v-if="abaAtual === 'pix'"
                :url="urlDePagamento"
                :pix="inscricao.pix"
            />
            <PagamentoComCartao
                v-else-if="chave_publica"
                :url="urlDePagamento"
                :valor="Number(inscricao.valor)"
                :chave-publica="chave_publica"
            />
        </template>

        <p
            v-else-if="inscricao.status === 'pendente'"
            class="text-sm text-muted-foreground"
        >
            Sua inscrição está em análise. A secretaria da igreja avisa você.
        </p>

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
