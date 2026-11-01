<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import PageHero from '@/components/PageHero.vue';
import { useSwal } from '@/composables/useSwal';
import gabinete from '@/routes/gabinete';

const props = defineProps<{
    origens: { value: string; label: string; registros: number }[];
    destinos: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Gabinete', href: '#' },
            { title: 'Transferir registros', href: '#' },
        ],
    },
});

const { confirmAction, toastError } = useSwal();
const form = useForm({
    origem_id: null as string | null,
    destino_id: null as string | null,
});

const quantidade = computed(
    () =>
        props.origens.find((origem) => origem.value === form.origem_id)
            ?.registros ?? 0,
);

async function transferir(): Promise<void> {
    const seguir = await confirmAction(
        'Transferir os registros?',
        `${quantidade.value} registro(s) passam para o pastor escolhido. Quem transfere não lê o conteúdo, e a operação fica no histórico.`,
        'Transferir',
    );

    if (seguir) {
        form.post(gabinete.transferencia.store.url(), {
            onError: () => toastError('Confira os campos destacados.'),
            onSuccess: () => form.reset(),
        });
    }
}
</script>

<template>
    <Head title="Transferir registros" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Transferir registros"
            eyebrow="Gabinete"
            description="Só para pastor desligado. Você vê a quantidade, nunca o conteúdo."
        />

        <form
            class="adm-card flex max-w-xl flex-col gap-4 p-5"
            @submit.prevent="transferir"
        >
            <CampoSelect
                v-model="form.origem_id"
                label="Pastor desligado"
                :opcoes="origens"
                rotulo-vazio="Escolha"
                :error="form.errors.origem_id"
            />
            <p v-if="form.origem_id" class="text-sm text-muted-foreground">
                {{ quantidade }} registro(s).
            </p>
            <CampoSelect
                v-model="form.destino_id"
                label="Passar para"
                :opcoes="destinos"
                rotulo-vazio="Escolha"
                :error="form.errors.destino_id"
            />
            <button
                type="submit"
                class="self-start rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="
                    form.processing || !form.origem_id || !form.destino_id
                "
            >
                Transferir
            </button>
        </form>
    </div>
</template>
