<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as fechamento from '@/routes/financeiro/fechamento';

type Mes = {
    competencia: string;
    rotulo: string;
    id: number | null;
    fechado: boolean;
    linhas_pendentes: number;
    motivo_reabertura: string | null;
};

const props = defineProps<{
    meses: Mes[];
    congregacao_id: number | null;
    congregacoes: OpcaoCongregacao[];
    tem_inicio: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Fechamento', href: '/financeiro/fechamento' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { confirmAction, toastError } = useSwal();

function trocar(valor: number | null): void {
    router.get(fechamento.index.url(), { congregacao_id: valor });
}

async function fechar(mes: Mes): Promise<void> {
    const seguir = await confirmAction(
        `Fechar ${mes.rotulo}?`,
        'Depois disso, o mês não aceita lançamento novo nem alteração.',
        'Fechar mês',
    );

    if (seguir) {
        router.post(
            fechamento.fechar.url(),
            {
                congregacao_id: props.congregacao_id,
                competencia: mes.competencia,
            },
            {
                preserveScroll: true,
                onError: (erros) => toastError(Object.values(erros)[0]),
            },
        );
    }
}

const reabrindo = ref<Mes | null>(null);
const form = useForm({ motivo: '' });

function reabrir(): void {
    if (reabrindo.value?.id) {
        form.post(fechamento.reabrir.url(reabrindo.value.id), {
            preserveScroll: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
            onSuccess: () => {
                reabrindo.value = null;
                form.reset();
            },
        });
    }
}
</script>

<template>
    <Head title="Fechamento" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Fecha"
            title-accent="mento"
            description="Mês fechado não muda. Reabrir pede motivo e fica registrado."
        />

        <div v-if="veTodasCongregacoes" class="max-w-xs">
            <CongregacaoSelect
                :model-value="congregacao_id"
                :congregacoes="congregacoes"
                @update:model-value="trocar"
            />
        </div>

        <section class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Mês</th>
                        <th>Situação</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="mes in meses" :key="mes.competencia">
                        <td class="font-medium">{{ mes.rotulo }}</td>
                        <td>
                            <StatusTag
                                :tone="mes.fechado ? 'success' : 'warning'"
                            >
                                {{ mes.fechado ? 'Fechado' : 'Aberto' }}
                            </StatusTag>
                            <span
                                v-if="mes.linhas_pendentes > 0"
                                class="ml-2 text-xs text-warning"
                            >
                                {{ mes.linhas_pendentes }} linha(s) do extrato
                                sem conciliar
                            </span>
                            <span
                                v-if="mes.motivo_reabertura"
                                class="ml-2 text-xs text-muted-foreground"
                            >
                                Reaberto: {{ mes.motivo_reabertura }}
                            </span>
                        </td>
                        <td class="text-right">
                            <template v-if="pode('financeiro.fechar')">
                                <button
                                    v-if="mes.fechado"
                                    type="button"
                                    class="text-sm font-medium"
                                    @click="reabrindo = mes"
                                >
                                    Reabrir
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    class="text-sm font-medium text-primary"
                                    @click="fechar(mes)"
                                >
                                    Fechar
                                </button>
                            </template>
                        </td>
                    </tr>
                    <tr v-if="meses.length === 0">
                        <td
                            colspan="3"
                            class="py-12 text-center text-[13px] text-muted-foreground"
                        >
                            {{
                                tem_inicio
                                    ? 'Nenhum mês encerrado ainda.'
                                    : 'Defina a data de início em Contas.'
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <Modal
        :open="reabrindo !== null"
        :title="`Reabrir ${reabrindo?.rotulo}`"
        @close="reabrindo = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="reabrir">
            <CampoTexto
                v-model="form.motivo"
                label="Motivo"
                :error="form.errors.motivo"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Reabrir mês
            </button>
        </form>
    </Modal>
</template>
