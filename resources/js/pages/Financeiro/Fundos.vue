<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarMoeda } from '@/lib/mascaras';
import * as fundosRoutes from '@/routes/financeiro/fundos';

type Fundo = {
    id: number;
    nome: string;
    descricao: string | null;
    saldo_inicial: string;
    ativo: boolean;
    saldo: string | null;
};

defineProps<{ fundos: Fundo[]; pode_editar: boolean }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Fundos', href: '/financeiro/fundos' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const modal = ref(false);
const emEdicao = ref<Fundo | null>(null);
const form = useForm({
    nome: '',
    descricao: null as string | null,
    saldo_inicial: 0 as number | string,
    ativo: true,
});

function abrir(fundo: Fundo | null): void {
    emEdicao.value = fundo;
    form.reset();
    form.clearErrors();

    if (fundo) {
        form.nome = fundo.nome;
        form.descricao = fundo.descricao;
        form.saldo_inicial = fundo.saldo_inicial;
        form.ativo = fundo.ativo;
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
        form.put(fundosRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(fundosRoutes.store.url(), opcoes);
    }
}
</script>

<template>
    <Head title="Fundos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Fun"
            title-accent="dos"
            description="Dinheiro com destino definido, como missões e construção."
        >
            <template
                v-if="pode_editar && pode('financeiro.cadastrar')"
                #actions
            >
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Novo fundo
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <section
                v-for="fundo in fundos"
                :key="fundo.id"
                class="adm-card flex flex-col gap-1 p-5"
                :class="{ 'opacity-50': !fundo.ativo }"
            >
                <div class="flex items-center justify-between gap-2">
                    <h2 class="adm-title text-sm">{{ fundo.nome }}</h2>
                    <button
                        v-if="pode_editar && pode('financeiro.editar')"
                        type="button"
                        aria-label="Editar fundo"
                        @click="abrir(fundo)"
                    >
                        <Pencil class="size-4" />
                    </button>
                </div>
                <p class="text-[13px] text-muted-foreground">
                    {{ fundo.descricao }}
                </p>
                <p
                    v-if="fundo.saldo !== null"
                    class="text-lg font-semibold tabular-nums"
                >
                    {{ formatarMoeda(fundo.saldo) }}
                </p>
            </section>
        </div>
    </div>

    <Modal
        :open="modal"
        :title="emEdicao ? 'Editar fundo' : 'Novo fundo'"
        @close="modal = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoTexto v-model="form.descricao" label="Descrição" />
            <div>
                <label class="field-label">Saldo inicial</label>
                <MoneyInput v-model="form.saldo_inicial" allow-negative />
            </div>
            <CheckboxField v-model="form.ativo" label="Fundo ativo" />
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
