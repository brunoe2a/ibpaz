<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as fornecedoresRoutes from '@/routes/financeiro/fornecedores';

type Fornecedor = {
    id: number;
    nome: string;
    documento: string | null;
    telefone: string | null;
    email: string | null;
    chave_pix: string | null;
    observacoes: string | null;
    ativo: boolean;
};

defineProps<{ fornecedores: Fornecedor[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Fornecedores', href: '/financeiro/fornecedores' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const modal = ref(false);
const emEdicao = ref<Fornecedor | null>(null);
const form = useForm({
    nome: '',
    documento: null as string | null,
    telefone: null as string | null,
    email: null as string | null,
    chave_pix: null as string | null,
    observacoes: null as string | null,
    ativo: true,
});

function abrir(fornecedor: Fornecedor | null): void {
    emEdicao.value = fornecedor;
    form.reset();
    form.clearErrors();

    if (fornecedor) {
        form.nome = fornecedor.nome;
        form.documento = fornecedor.documento;
        form.telefone = fornecedor.telefone;
        form.email = fornecedor.email;
        form.chave_pix = fornecedor.chave_pix;
        form.observacoes = fornecedor.observacoes;
        form.ativo = fornecedor.ativo;
    }

    modal.value = true;
}

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
        },
    };

    if (emEdicao.value) {
        form.put(fornecedoresRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(fornecedoresRoutes.store.url(), opcoes);
    }
}
</script>

<template>
    <Head title="Fornecedores" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Fornece"
            title-accent="dores"
            description="Quem presta serviço ou vende para a igreja."
        >
            <template v-if="pode('financeiro.cadastrar')" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Novo fornecedor
                </button>
            </template>
        </PageHero>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Documento</th>
                            <th>Telefone</th>
                            <th>Chave Pix</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="fornecedor in fornecedores"
                            :key="fornecedor.id"
                            :class="{ 'opacity-50': !fornecedor.ativo }"
                        >
                            <td class="font-medium">{{ fornecedor.nome }}</td>
                            <td>{{ fornecedor.documento }}</td>
                            <td>{{ fornecedor.telefone }}</td>
                            <td>{{ fornecedor.chave_pix }}</td>
                            <td class="text-right">
                                <button
                                    v-if="pode('financeiro.editar')"
                                    type="button"
                                    aria-label="Editar fornecedor"
                                    @click="abrir(fornecedor)"
                                >
                                    <Pencil class="size-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="fornecedores.length === 0">
                            <td
                                colspan="5"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum fornecedor cadastrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <Modal
        :open="modal"
        :title="emEdicao ? 'Editar fornecedor' : 'Novo fornecedor'"
        @close="modal = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoTexto
                v-model="form.documento"
                label="CPF ou CNPJ"
                :error="form.errors.documento"
            />
            <CampoTexto v-model="form.telefone" label="Telefone" />
            <CampoTexto
                v-model="form.email"
                label="E-mail"
                :error="form.errors.email"
            />
            <CampoTexto v-model="form.chave_pix" label="Chave Pix" />
            <CampoArea v-model="form.observacoes" label="Observações" />
            <CheckboxField v-model="form.ativo" label="Fornecedor ativo" />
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
