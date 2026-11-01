<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import ebd from '@/routes/ebd';

const props = defineProps<{
    congregacao_id: number | null;
    periodos: {
        id: number;
        nome: string;
        inicio: string;
        fim: string;
        status: string;
        status_rotulo: string;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Escola Dominical', href: '/ebd' },
            { title: 'Períodos', href: '/ebd/periodos' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const tom: Record<string, string> = {
    planejado: 'info',
    ativo: 'success',
    encerrado: 'neutral',
};

const modal = ref(false);
const form = useForm({
    congregacao_id: props.congregacao_id,
    nome: '',
    inicio: null as string | null,
    fim: null as string | null,
});

function salvar(): void {
    form.post(ebd.periodos.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

function mudar(id: number, status: string): void {
    router.post(
        ebd.periodos.status.url(id),
        { status },
        {
            preserveScroll: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
        },
    );
}
</script>

<template>
    <Head title="Períodos da EBD" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero title="Perí" title-accent="odos">
            <template v-if="pode('ebd.cadastrar')" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Novo período
                </button>
            </template>
        </PageHero>

        <section class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Período</th>
                        <th>Datas</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="periodo in periodos" :key="periodo.id">
                        <td class="font-medium">{{ periodo.nome }}</td>
                        <td>
                            {{ formatarData(periodo.inicio) }} a
                            {{ formatarData(periodo.fim) }}
                        </td>
                        <td>
                            <StatusTag :tone="tom[periodo.status]">
                                {{ periodo.status_rotulo }}
                            </StatusTag>
                        </td>
                        <td class="text-right text-[13px] font-medium">
                            <Link
                                v-if="periodo.status !== 'encerrado'"
                                :href="ebd.periodos.promocao.url(periodo.id)"
                                class="mr-3 text-primary"
                            >
                                Promoção
                            </Link>
                            <a
                                :href="ebd.periodos.relatorio.url(periodo.id)"
                                class="mr-3"
                            >
                                Relatório
                            </a>
                            <template v-if="pode('ebd.editar')">
                                <button
                                    v-if="periodo.status === 'planejado'"
                                    type="button"
                                    class="text-primary"
                                    @click="mudar(periodo.id, 'ativo')"
                                >
                                    Ativar
                                </button>
                                <button
                                    v-if="periodo.status === 'ativo'"
                                    type="button"
                                    @click="mudar(periodo.id, 'encerrado')"
                                >
                                    Encerrar
                                </button>
                            </template>
                        </td>
                    </tr>
                    <tr v-if="periodos.length === 0">
                        <td
                            colspan="4"
                            class="py-12 text-center text-[13px] text-muted-foreground"
                        >
                            Crie o primeiro período.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <Modal :open="modal" title="Novo período" @close="modal = false">
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                placeholder="2027, 1º trimestre"
                :error="form.errors.nome"
            />
            <CampoData
                v-model="form.inicio"
                label="Início"
                :error="form.errors.inicio"
            />
            <CampoData
                v-model="form.fim"
                label="Fim"
                :error="form.errors.fim"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Criar
            </button>
        </form>
    </Modal>
</template>
