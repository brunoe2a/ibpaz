<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import * as contagensRoutes from '@/routes/financeiro/contagens';

const props = defineProps<{
    contagens: {
        id: number;
        data: string;
        conta_nome: string | null;
        status: string;
        status_rotulo: string;
        total: number;
        contadores: string;
    }[];
    contas: { value: string; label: string; congregacao_id: number }[];
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Contagem do culto', href: '/financeiro/contagens' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const tom: Record<string, string> = {
    aberta: 'warning',
    conferida: 'info',
    lancada: 'success',
};

const modal = ref(false);
const form = useForm({
    congregacao_id: props.congregacao_padrao,
    conta_id: null as string | null,
    data_culto: new Date().toLocaleDateString('en-CA') as string | null,
});

const contasDoForm = computed(() =>
    props.contas.filter((c) => c.congregacao_id === form.congregacao_id),
);

function criar(): void {
    form.post(contagensRoutes.store.url(), {
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <Head title="Contagem do culto" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Contagem do "
            title-accent="culto"
            description="Duas pessoas contam, conferem e só depois o valor entra no financeiro."
        >
            <template v-if="pode('contribuicoes.cadastrar')" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Nova contagem
                </button>
            </template>
        </PageHero>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Conta</th>
                            <th>Contadores</th>
                            <th class="text-right">Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="contagem in contagens" :key="contagem.id">
                            <td>
                                <Link
                                    :href="
                                        contagensRoutes.show.url(contagem.id)
                                    "
                                    class="font-medium hover:text-primary"
                                >
                                    {{ formatarData(contagem.data) }}
                                </Link>
                            </td>
                            <td>{{ contagem.conta_nome }}</td>
                            <td>{{ contagem.contadores }}</td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(contagem.total) }}
                            </td>
                            <td>
                                <StatusTag :tone="tom[contagem.status]">
                                    {{ contagem.status_rotulo }}
                                </StatusTag>
                            </td>
                        </tr>
                        <tr v-if="contagens.length === 0">
                            <td
                                colspan="5"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma contagem ainda.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <Modal :open="modal" title="Nova contagem" @close="modal = false">
        <form class="flex flex-col gap-4" @submit.prevent="criar">
            <div v-if="veTodasCongregacoes">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                />
            </div>
            <CampoData
                v-model="form.data_culto"
                label="Data do culto"
                :error="form.errors.data_culto"
            />
            <CampoSelect
                v-model="form.conta_id"
                label="Conta de destino"
                :opcoes="contasDoForm"
                :error="form.errors.conta_id"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Começar
            </button>
        </form>
    </Modal>
</template>
