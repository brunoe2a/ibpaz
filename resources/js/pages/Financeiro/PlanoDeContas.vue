<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Power } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as planoRoutes from '@/routes/financeiro/plano';

type Plano = {
    id: number;
    codigo: string;
    nome: string;
    tipo: string;
    pai_id: number | null;
    aceita_lancamento: boolean;
    automatica: boolean;
    imobilizado: boolean;
    codigo_contabil: string | null;
    ativa: boolean;
};

const props = defineProps<{ planos: Plano[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Plano de contas', href: '/financeiro/plano' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const raizes = computed(() => props.planos.filter((p) => p.pai_id === null));
const filhas = (id: number) => props.planos.filter((p) => p.pai_id === id);

const pai = ref<Plano | null>(null);
const form = useForm({
    pai_id: null as number | null,
    codigo: '',
    nome: '',
    codigo_contabil: null as string | null,
});

function abrir(plano: Plano): void {
    pai.value = plano;
    form.reset();
    form.pai_id = plano.id;
    form.codigo = `${plano.codigo}.${String(filhas(plano.id).length + 1).padStart(2, '0')}`;
}

function salvar(): void {
    form.post(planoRoutes.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            pai.value = null;
        },
    });
}

const emEdicao = ref<Plano | null>(null);
const formEdicao = useForm({
    nome: '',
    codigo_contabil: null as string | null,
    ativa: true,
    imobilizado: false,
});

function editar(plano: Plano): void {
    emEdicao.value = plano;
    formEdicao.nome = plano.nome;
    formEdicao.codigo_contabil = plano.codigo_contabil;
    formEdicao.ativa = plano.ativa;
    formEdicao.imobilizado = plano.imobilizado;
}

function salvarEdicao(): void {
    if (emEdicao.value) {
        formEdicao.put(planoRoutes.update.url(emEdicao.value.id), {
            preserveScroll: true,
            onError: () => toastError('Confira os campos destacados.'),
            onSuccess: () => {
                emEdicao.value = null;
            },
        });
    }
}

function alternar(plano: Plano): void {
    router.put(
        planoRoutes.update.url(plano.id),
        {
            nome: plano.nome,
            codigo_contabil: plano.codigo_contabil,
            ativa: !plano.ativa,
            imobilizado: plano.imobilizado,
        },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Plano de contas" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Plano de "
            title-accent="contas"
            description="Conta com movimento não sai do plano: é inativada."
        />

        <section
            v-for="raiz in raizes"
            :key="raiz.id"
            class="adm-card flex flex-col gap-2 p-5"
        >
            <div class="flex items-center justify-between gap-3">
                <h2 class="adm-title text-sm">
                    {{ raiz.codigo }} {{ raiz.nome }}
                </h2>
                <button
                    v-if="pode('financeiro.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-1 text-sm font-medium text-primary"
                    @click="abrir(raiz)"
                >
                    <Plus class="size-4" />
                    Nova conta
                </button>
            </div>
            <ul class="flex flex-col gap-1 text-sm">
                <li
                    v-for="plano in filhas(raiz.id)"
                    :key="plano.id"
                    class="flex items-center justify-between gap-3 rounded-[10px] px-2 py-1.5 hover:bg-secondary"
                    :class="{ 'opacity-50': !plano.ativa }"
                >
                    <span>
                        <span class="font-mono text-xs text-muted-foreground">
                            {{ plano.codigo }}
                        </span>
                        {{ plano.nome }}
                    </span>
                    <span class="flex items-center gap-2">
                        <StatusTag v-if="plano.automatica" tone="info">
                            Automática
                        </StatusTag>
                        <button
                            v-if="pode('financeiro.editar')"
                            type="button"
                            aria-label="Editar"
                            @click="editar(plano)"
                        >
                            <Pencil class="size-4" />
                        </button>
                        <button
                            v-if="pode('financeiro.editar')"
                            type="button"
                            :aria-label="plano.ativa ? 'Inativar' : 'Ativar'"
                            @click="alternar(plano)"
                        >
                            <Power class="size-4" />
                        </button>
                    </span>
                </li>
            </ul>
        </section>
    </div>

    <Modal
        :open="emEdicao !== null"
        title="Editar conta do plano"
        @close="emEdicao = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarEdicao">
            <CampoTexto
                v-model="formEdicao.nome"
                label="Nome"
                :error="formEdicao.errors.nome"
            />
            <CampoTexto
                v-model="formEdicao.codigo_contabil"
                label="Código contábil"
                :error="formEdicao.errors.codigo_contabil"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="formEdicao.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>

    <Modal
        :open="pai !== null"
        title="Nova conta do plano"
        :eyebrow="pai?.nome"
        @close="pai = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.codigo"
                label="Código"
                :error="form.errors.codigo"
            />
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoTexto
                v-model="form.codigo_contabil"
                label="Código contábil"
                :error="form.errors.codigo_contabil"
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
