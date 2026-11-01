<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import PessoaSelect from '@/components/PessoaSelect.vue';
import type { PessoaEncontrada } from '@/components/PessoaSelect.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import gabinete from '@/routes/gabinete';

type Acompanhamento = {
    id: number;
    pessoa: string;
    status: string;
    proximo_contato_em: string | null;
    meu: boolean;
};

defineProps<{ acompanhamentos: Acompanhamento[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Gabinete', href: '/gabinete' },
            { title: 'Acompanhamentos', href: '#' },
        ],
    },
});

const situacoes = [
    { value: 'ativo', label: 'Ativo' },
    { value: 'pausado', label: 'Pausado' },
    { value: 'encerrado', label: 'Encerrado' },
];

const { toastError } = useSwal();
const modal = ref(false);
const form = useForm({
    pessoa_tipo: null as string | null,
    pessoa_id: null as number | null,
    nome_livre: '',
    motivo: '',
    proximo_contato_em: null as string | null,
});

function escolher(pessoa: PessoaEncontrada): void {
    form.pessoa_tipo = pessoa.tipo;
    form.pessoa_id = pessoa.id;
    form.nome_livre = pessoa.nome;
}

function salvar(): void {
    form.post(gabinete.acompanhamentos.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

function mudar(item: Acompanhamento, status: string | number | null): void {
    router.put(
        gabinete.acompanhamentos.update.url(item.id),
        { status, proximo_contato_em: item.proximo_contato_em },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Acompanhamentos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Acompanhamentos"
            eyebrow="Gabinete"
            description="Quem você está acompanhando e o próximo contato."
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Novo acompanhamento
                </button>
            </template>
        </PageHero>

        <div class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Pessoa</th>
                        <th>Próximo contato</th>
                        <th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in acompanhamentos" :key="item.id">
                        <td>{{ item.pessoa }}</td>
                        <td>
                            {{ formatarData(item.proximo_contato_em) || '—' }}
                        </td>
                        <td class="w-44">
                            <SimpleSelect
                                :model-value="item.status"
                                :options="situacoes"
                                :disabled="!item.meu"
                                @update:model-value="mudar(item, $event)"
                            />
                        </td>
                    </tr>
                    <tr v-if="acompanhamentos.length === 0">
                        <td colspan="3" class="text-muted-foreground">
                            Nenhum acompanhamento.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal :open="modal" title="Novo acompanhamento" @close="modal = false">
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <PessoaSelect
                label="Membro ou visitante"
                :error="form.errors.pessoa_id"
                @selecionar="escolher"
            />
            <CampoTexto
                v-model="form.nome_livre"
                label="Nome, se for alguém sem cadastro"
                :error="form.errors.nome_livre"
            />
            <CampoArea
                v-model="form.motivo"
                label="Motivo"
                :error="form.errors.motivo"
            />
            <CampoData
                v-model="form.proximo_contato_em"
                label="Próximo contato"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>
</template>
