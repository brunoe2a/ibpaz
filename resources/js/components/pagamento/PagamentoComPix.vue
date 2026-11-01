<script setup lang="ts">
import { useForm, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import { useSwal } from '@/composables/useSwal';

const props = withDefaults(
    defineProps<{
        url: string;
        /** Props que a tela recarrega para perceber a confirmação. */
        recarregar?: string[];
        pedeCpf?: boolean;
        pix: { copia_e_cola: string; qr_base64: string } | null;
    }>(),
    { recarregar: () => ['inscricao'], pedeCpf: true },
);

const { toastError, toastSuccess } = useSwal();

const form = useForm({ metodo: 'pix', cpf: '' });

const erroGeral = computed(
    () => (form.errors as Record<string, string | undefined>).pagamento,
);

// Sem isto a pessoa pagaria e ficaria olhando um QR Code até recarregar a tela.
usePoll(10000, { only: props.recarregar });

function gerar(): void {
    form.post(props.url, { preserveScroll: true });
}

async function copiar(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.pix?.copia_e_cola ?? '');
        toastSuccess('Código Pix copiado.');
    } catch {
        toastError(
            'Não foi possível copiar. Selecione o código e copie à mão.',
        );
    }
}
</script>

<template>
    <div v-if="pix" class="space-y-3">
        <img
            :src="`data:image/png;base64,${pix.qr_base64}`"
            alt="QR Code do Pix"
            class="mx-auto size-56 rounded-[10px] bg-white p-2"
        />

        <div>
            <label class="field-label" for="pix-copia-e-cola">
                Pix copia e cola
            </label>
            <input
                id="pix-copia-e-cola"
                :value="pix.copia_e_cola"
                readonly
                class="field-input mt-1"
            />
        </div>

        <button
            type="button"
            class="inline-flex w-full items-center justify-center rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
            @click="copiar"
        >
            Copiar código
        </button>

        <p class="text-xs text-muted-foreground">
            Depois de pagar, esta tela confirma sozinha em alguns segundos.
        </p>
    </div>

    <form v-else class="space-y-4" @submit.prevent="gerar">
        <CampoTexto
            v-if="pedeCpf"
            v-model="form.cpf"
            label="CPF de quem vai pagar"
            placeholder="000.000.000-00"
            mascara="###.###.###-##"
            autocomplete="off"
            :error="form.errors.cpf"
        />

        <InputError :message="erroGeral" />

        <button
            type="submit"
            class="inline-flex w-full items-center justify-center rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
            :disabled="form.processing"
        >
            {{ form.processing ? 'Gerando...' : 'Gerar Pix' }}
        </button>
    </form>
</template>
