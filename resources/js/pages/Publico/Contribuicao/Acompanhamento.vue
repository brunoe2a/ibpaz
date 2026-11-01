<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PagamentoComCartao from '@/components/pagamento/PagamentoComCartao.vue';
import PagamentoComPix from '@/components/pagamento/PagamentoComPix.vue';
import StatusTag from '@/components/StatusTag.vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import { formatarMoeda } from '@/lib/mascaras';
import * as contribuicao from '@/routes/contribuicao';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{
    token: string;
    pagamento: {
        status: string;
        status_rotulo: string;
        tipo: string | null;
        valor: string;
        metodo: string;
        pode_pagar: boolean;
        tem_recibo: boolean;
        pix: { copia_e_cola: string; qr_base64: string } | null;
    };
    chave_publica: string | null;
    ambiente_de_teste: boolean;
    pix_pede_cpf: boolean;
}>();

const urlDePagamento = computed(() => contribuicao.pagar.url(props.token));

const tom: Record<string, string> = {
    aguardando: 'warning',
    aprovado: 'success',
    recusado: 'danger',
    cancelado: 'neutral',
    estornado: 'neutral',
};
</script>

<template>
    <Head title="Sua contribuição">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <section class="adm-card space-y-4 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="adm-title text-base">
                {{ pagamento.tipo }}: {{ formatarMoeda(pagamento.valor) }}
            </h1>
            <StatusTag :tone="tom[pagamento.status]">
                {{ pagamento.status_rotulo }}
            </StatusTag>
        </div>

        <p
            v-if="ambiente_de_teste"
            class="rounded-[10px] bg-warning-soft px-3 py-2 text-xs font-medium text-warning-soft-foreground"
        >
            Ambiente de teste: nenhum pagamento feito aqui é real.
        </p>

        <template v-if="pagamento.status === 'aprovado'">
            <p class="text-sm text-muted-foreground">
                Recebemos sua contribuição. Obrigado!
            </p>
            <a
                v-if="pagamento.tem_recibo"
                :href="contribuicao.recibo.url(token)"
                class="inline-flex w-full items-center justify-center rounded-[10px] border border-border px-5 py-3 text-sm font-medium"
            >
                Baixar recibo
            </a>
        </template>

        <template v-else-if="pagamento.pode_pagar">
            <PagamentoComPix
                v-if="pagamento.metodo === 'pix'"
                :url="urlDePagamento"
                :recarregar="['pagamento']"
                :pede-cpf="pix_pede_cpf"
                :pix="pagamento.pix"
            />
            <PagamentoComCartao
                v-else-if="chave_publica"
                :url="urlDePagamento"
                :valor="Number(pagamento.valor)"
                :chave-publica="chave_publica"
            />
        </template>

        <p
            v-else-if="pagamento.status === 'aguardando'"
            class="text-sm text-muted-foreground"
        >
            Estamos aguardando a confirmação do pagamento.
        </p>

        <template v-else>
            <p class="text-sm text-muted-foreground">
                Este pagamento não foi concluído.
            </p>
            <Link
                :href="contribuicao.formulario.url()"
                class="inline-flex w-full items-center justify-center rounded-[10px] bg-primary px-5 py-3 text-sm font-medium text-primary-foreground"
            >
                Começar de novo
            </Link>
        </template>
    </section>
</template>
