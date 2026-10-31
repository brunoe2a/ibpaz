<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useSwal } from '@/composables/useSwal';
import { criarBricks } from '@/composables/useMercadoPago';
import type { DadosDoCartao } from '@/composables/useMercadoPago';
import * as inscricaoEvento from '@/routes/inscricao-evento';

const props = defineProps<{
    token: string;
    valor: number;
    chavePublica: string;
}>();

const CONTAINER = 'cartao-mercado-pago';

const { toastError } = useSwal();
const carregando = ref(true);
const indisponivel = ref(false);

let brick: { unmount: () => void } | null = null;
let desmontado = false;
let espera: ReturnType<typeof setTimeout> | undefined;

// O Brick pode falhar sem avisar nenhum callback: sem este limite, a tela ficaria
// para sempre em "Carregando".
const LIMITE_DE_ESPERA_MS = 15000;

function marcarIndisponivel(): void {
    clearTimeout(espera);
    carregando.value = false;
    indisponivel.value = true;
}

function enviar(
    dados: DadosDoCartao,
    adicionais?: { paymentTypeId?: string },
): Promise<void> {
    return new Promise((resolve, reject) => {
        router.post(
            inscricaoEvento.pagar.url(props.token),
            {
                metodo: 'cartao',
                token: dados.token,
                payment_method_id: dados.payment_method_id,
                payment_type: adicionais?.paymentTypeId ?? 'credit_card',
                email: dados.payer.email,
                cpf: dados.payer.identification.number,
            },
            {
                preserveScroll: true,
                onSuccess: () => resolve(),
                onError: (erros) => {
                    toastError(
                        erros.pagamento ??
                            'Confira os dados do cartão e tente de novo.',
                    );
                    reject(new Error('Pagamento não concluído.'));
                },
            },
        );
    });
}

onMounted(async () => {
    espera = setTimeout(marcarIndisponivel, LIMITE_DE_ESPERA_MS);

    try {
        const bricks = await criarBricks(props.chavePublica);

        const criado = await bricks.create('cardPayment', CONTAINER, {
            initialization: { amount: props.valor },
            customization: { paymentMethods: { maxInstallments: 1 } },
            callbacks: {
                onReady: () => {
                    clearTimeout(espera);
                    carregando.value = false;
                },
                onError: (erro) => {
                    // Erro de digitação chega aqui também e o Brick já o mostra.
                    if ((erro as { type?: string }).type === 'critical') {
                        marcarIndisponivel();
                    }
                },
                onSubmit: enviar,
            },
        });

        if (desmontado) {
            criado.unmount();

            return;
        }

        brick = criado;
    } catch {
        marcarIndisponivel();
    }
});

onBeforeUnmount(() => {
    desmontado = true;
    clearTimeout(espera);
    brick?.unmount();
});
</script>

<template>
    <div>
        <p v-if="carregando" class="text-sm text-muted-foreground">
            Carregando o pagamento seguro...
        </p>
        <p v-if="indisponivel" class="text-sm text-muted-foreground">
            Não conseguimos abrir o pagamento com cartão agora. Tente de novo em
            alguns minutos ou pague com Pix.
        </p>
        <div :id="CONTAINER" />
    </div>
</template>
