<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import * as portalGabinete from '@/routes/portal/gabinete';

type Opcao = { value: string; label: string };
type Vaga = { inicio: string; fim: string; rotulo: string };

export type DadosDoGabinete = {
    pastores: Opcao[];
    categorias: Opcao[];
    meus: {
        id: number;
        inicio: string;
        pastor: string | null;
        status: string;
        status_rotulo: string;
    }[];
};

defineProps<{ gabinete: DadosDoGabinete }>();

const { confirmAction, toastError } = useSwal();
const dia = ref<string | null>(null);
const vagas = ref<Vaga[]>([]);

const form = useForm({
    pastor_id: null as string | null,
    categoria: null as string | null,
    inicio_em: null as string | null,
    fim_em: null as string | null,
});

watch([() => form.pastor_id, dia], async ([pastor, data]) => {
    vagas.value = [];
    form.inicio_em = null;

    if (!pastor || !data) {
        return;
    }

    try {
        const resposta = await fetch(
            portalGabinete.vagas.url({ query: { pastor_id: pastor, data } }),
            { headers: { Accept: 'application/json' } },
        );

        vagas.value = await resposta.json();
    } catch {
        toastError('Não foi possível buscar os horários.');
    }
});

function pedir(): void {
    form.fim_em =
        vagas.value.find((vaga) => vaga.inicio === form.inicio_em)?.fim ?? null;

    form.post(portalGabinete.solicitar.url(), {
        preserveScroll: true,
        onError: () => toastError('Este horário não está mais livre.'),
        onSuccess: () => {
            form.reset();
            dia.value = null;
        },
    });
}

function quando(valor: string): string {
    return `${valor.slice(8, 10)}/${valor.slice(5, 7)} às ${valor.slice(11, 16)}`;
}

async function cancelar(id: number): Promise<void> {
    if (await confirmAction('Cancelar este horário?', '', 'Cancelar horário')) {
        router.post(
            portalGabinete.responder.url(id),
            { status: 'cancelado' },
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <section
        v-if="gabinete.pastores.length > 0"
        class="adm-card flex flex-col gap-3 p-5 text-sm"
    >
        <p class="adm-eyebrow">Falar com o pastor</p>

        <div
            v-for="item in gabinete.meus"
            :key="item.id"
            class="flex items-center justify-between gap-2"
        >
            <span>{{ quando(item.inicio) }}, {{ item.pastor }}</span>
            <span class="flex items-center gap-2">
                <StatusTag tone="info">{{ item.status_rotulo }}</StatusTag>
                <button
                    v-if="['solicitado', 'confirmado'].includes(item.status)"
                    type="button"
                    class="text-xs font-medium text-destructive"
                    @click="cancelar(item.id)"
                >
                    Cancelar
                </button>
            </span>
        </div>

        <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="pedir">
            <CampoSelect
                v-model="form.pastor_id"
                label="Pastor"
                :opcoes="gabinete.pastores"
                rotulo-vazio="Escolha"
            />
            <CampoSelect
                v-model="form.categoria"
                label="Assunto"
                :opcoes="gabinete.categorias"
                rotulo-vazio="Escolha"
                :error="form.errors.categoria"
            />
            <CampoData v-model="dia" label="Dia" />
            <CampoSelect
                v-model="form.inicio_em"
                label="Horário"
                :opcoes="
                    vagas.map((vaga) => ({
                        value: vaga.inicio,
                        label: vaga.rotulo,
                    }))
                "
                :rotulo-vazio="dia ? 'Sem horário neste dia' : 'Escolha o dia'"
                :error="form.errors.inicio_em"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                :disabled="
                    form.processing || !form.inicio_em || !form.categoria
                "
            >
                Pedir horário
            </button>
        </form>
    </section>
</template>
