<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, Plus, X } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import gabinete from '@/routes/gabinete';

type Opcao = { value: string; label: string };

const props = defineProps<{
    data: string;
    agendamentos: {
        id: number;
        inicio: string;
        pastor: string | null;
        pessoa: string;
        status: string;
        status_rotulo: string;
    }[];
    pastores: Opcao[];
    membros: Opcao[];
    congregacao_padrao: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Gabinete', href: '#' },
            { title: 'Agenda', href: '#' },
        ],
    },
});

const { confirmAction, toastError } = useSwal();
const modal = ref(false);
const dia = ref(props.data);
const vagas = ref<{ inicio: string; rotulo: string }[]>([]);

const form = useForm({
    congregacao_id: props.congregacao_padrao,
    pastor_id: null as string | null,
    inicio_em: null as string | null,
    tipo: 'gabinete',
    membro_id: null as string | null,
    nome_livre: '',
});

watch([() => form.pastor_id, dia], async ([pastor, data]) => {
    vagas.value = [];
    form.inicio_em = null;

    if (!pastor || !data) {
        return;
    }

    try {
        const resposta = await fetch(
            gabinete.secretaria.vagas.url({
                query: { pastor_id: pastor, data },
            }),
            { headers: { Accept: 'application/json' } },
        );

        vagas.value = await resposta.json();
    } catch {
        toastError('Não foi possível buscar os horários.');
    }
});

function salvar(): void {
    form.post(gabinete.secretaria.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

async function cancelar(id: number): Promise<void> {
    if (await confirmAction('Cancelar este horário?', '', 'Cancelar horário')) {
        router.post(
            gabinete.secretaria.cancelar.url(id),
            {},
            { preserveScroll: true },
        );
    }
}

const remarcando = ref<number | null>(null);
const remarcacao = useForm({ novo: '', inicio_em: '' });

function remarcar(): void {
    if (remarcando.value === null) {
        return;
    }

    remarcacao
        .transform((dados) => ({ inicio_em: `${dados.novo}:00-04:00` }))
        .post(gabinete.secretaria.remarcar.url(remarcando.value), {
            preserveScroll: true,
            onError: () => toastError('Este horário não está livre.'),
            onSuccess: () => {
                remarcando.value = null;
                remarcacao.reset();
            },
        });
}

function quando(valor: string): string {
    return `${valor.slice(8, 10)}/${valor.slice(5, 7)} ${valor.slice(11, 16)}`;
}
</script>

<template>
    <Head title="Agenda do gabinete" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Agenda do gabinete"
            eyebrow="Secretaria"
            description="Dia, hora e nome. O assunto fica com o pastor."
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Marcar horário
                </button>
            </template>
        </PageHero>

        <div class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Quando</th>
                        <th>Pastor</th>
                        <th>Pessoa</th>
                        <th>Situação</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in agendamentos" :key="item.id">
                        <td>{{ quando(item.inicio) }}</td>
                        <td>{{ item.pastor }}</td>
                        <td>{{ item.pessoa }}</td>
                        <td>
                            <StatusTag tone="info">
                                {{ item.status_rotulo }}
                            </StatusTag>
                        </td>
                        <td>
                            <button
                                v-if="
                                    ['solicitado', 'confirmado'].includes(
                                        item.status,
                                    )
                                "
                                type="button"
                                aria-label="Remarcar horário"
                                class="mr-3 text-primary"
                                @click="remarcando = item.id"
                            >
                                <CalendarClock class="size-4" />
                            </button>
                            <button
                                v-if="
                                    ['solicitado', 'confirmado'].includes(
                                        item.status,
                                    )
                                "
                                type="button"
                                aria-label="Cancelar horário"
                                class="text-destructive"
                                @click="cancelar(item.id)"
                            >
                                <X class="size-4" />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="agendamentos.length === 0">
                        <td colspan="5" class="text-muted-foreground">
                            Nenhum horário nos próximos 7 dias.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal
        :open="remarcando !== null"
        title="Remarcar horário"
        @close="remarcando = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="remarcar">
            <CampoTexto
                v-model="remarcacao.novo"
                label="Novo dia e hora"
                type="datetime-local"
                :error="remarcacao.errors.inicio_em"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="remarcacao.processing || !remarcacao.novo"
            >
                Remarcar
            </button>
        </form>
    </Modal>

    <Modal :open="modal" title="Marcar horário" @close="modal = false">
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoSelect
                v-model="form.pastor_id"
                label="Pastor"
                :opcoes="pastores"
                :error="form.errors.pastor_id"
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
                rotulo-vazio="Escolha o pastor e o dia"
                :error="form.errors.inicio_em"
            />
            <CampoSelect
                v-model="form.membro_id"
                label="Membro"
                :opcoes="membros"
                rotulo-vazio="Sem cadastro"
            />
            <CampoTexto
                v-if="!form.membro_id"
                v-model="form.nome_livre"
                label="Nome"
                :error="form.errors.nome_livre"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Marcar
            </button>
        </form>
    </Modal>
</template>
