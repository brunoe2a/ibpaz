<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import pg from '@/routes/pg';

type Opcao = { value: string; label: string };

type Regiao = {
    id: number;
    nome: string;
    supervisor: string | null;
    supervisor_membro_id: number | null;
    grupos_count: number;
};

const props = defineProps<{
    congregacao_id: number | null;
    redes: {
        id: number;
        nome: string;
        coordenador: string | null;
        regioes: Regiao[];
    }[];
    membros: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Organização', href: '/pgs/organizacao' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const rede = useForm({
    congregacao_id: props.congregacao_id,
    nome: '',
    coordenador_membro_id: null as string | null,
});

const regiao = useForm({
    rede_id: null as string | null,
    nome: '',
    supervisor_membro_id: null as string | null,
});

const editando = ref<Regiao | null>(null);
const edicao = useForm({
    nome: '',
    supervisor_membro_id: null as string | null,
});

function editar(item: Regiao): void {
    edicao.clearErrors();
    edicao.nome = item.nome;
    edicao.supervisor_membro_id = item.supervisor_membro_id
        ? String(item.supervisor_membro_id)
        : null;
    editando.value = item;
}

function salvarEdicao(): void {
    if (!editando.value) {
        return;
    }

    edicao.put(pg.regioes.update.url(editando.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            editando.value = null;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

function excluir(item: Regiao): void {
    void confirmDelete(
        `A região ${item.nome} será removida.`,
        pg.regioes.destroy.url(item.id),
        {
            preserveState: true,
            onError: () =>
                toastError(
                    'Esta região tem PG vinculado. Mude o PG de região antes.',
                ),
        },
    );
}

function salvarRede(): void {
    rede.post(pg.redes.store.url(), {
        preserveScroll: true,
        onSuccess: () => rede.reset('nome', 'coordenador_membro_id'),
    });
}

function salvarRegiao(): void {
    if (regiao.rede_id) {
        regiao.post(pg.regioes.store.url(Number(regiao.rede_id)), {
            preserveScroll: true,
            onSuccess: () => regiao.reset('nome', 'supervisor_membro_id'),
        });
    }
}
</script>

<template>
    <Head title="Organização dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Organi"
            title-accent="zação"
            description="Redes, regiões, coordenadores e supervisores."
        />

        <section
            v-for="item in redes"
            :key="item.id"
            class="adm-card flex flex-col gap-2 p-5 text-sm"
        >
            <h2 class="adm-title text-sm">
                {{ item.nome }}
                <span v-if="item.coordenador" class="font-normal">
                    · {{ item.coordenador }}
                </span>
            </h2>
            <div
                v-for="linha in item.regioes"
                :key="linha.id"
                class="flex items-center justify-between gap-3"
            >
                <span>
                    {{ linha.nome }} · Supervisor:
                    {{ linha.supervisor ?? 'nenhum' }} ·
                    {{ linha.grupos_count }} PG(s)
                </span>
                <span class="flex items-center gap-3">
                    <button
                        v-if="pode('pequenos-grupos.editar')"
                        type="button"
                        class="text-muted-foreground hover:text-primary"
                        aria-label="Editar região"
                        @click="editar(linha)"
                    >
                        <Pencil class="size-4" />
                    </button>
                    <button
                        v-if="
                            pode('pequenos-grupos.deletar') &&
                            linha.grupos_count === 0
                        "
                        type="button"
                        class="text-muted-foreground hover:text-destructive"
                        aria-label="Excluir região"
                        @click="excluir(linha)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </span>
            </div>
        </section>

        <div
            v-if="pode('pequenos-grupos.cadastrar')"
            class="grid gap-6 lg:grid-cols-2"
        >
            <form
                class="adm-card flex flex-col gap-3 p-5"
                @submit.prevent="salvarRede"
            >
                <h2 class="adm-title text-sm">Nova rede</h2>
                <CampoTexto
                    v-model="rede.nome"
                    label="Nome"
                    :error="rede.errors.nome"
                />
                <CampoSelect
                    v-model="rede.coordenador_membro_id"
                    label="Coordenador"
                    :opcoes="membros"
                    rotulo-vazio="Nenhum"
                />
                <button
                    type="submit"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Criar rede
                </button>
            </form>

            <form
                class="adm-card flex flex-col gap-3 p-5"
                @submit.prevent="salvarRegiao"
            >
                <h2 class="adm-title text-sm">Nova região</h2>
                <CampoSelect
                    v-model="regiao.rede_id"
                    label="Rede"
                    :opcoes="
                        redes.map((r) => ({
                            value: String(r.id),
                            label: r.nome,
                        }))
                    "
                />
                <CampoTexto
                    v-model="regiao.nome"
                    label="Nome"
                    :error="regiao.errors.nome"
                />
                <CampoSelect
                    v-model="regiao.supervisor_membro_id"
                    label="Supervisor"
                    :opcoes="membros"
                    rotulo-vazio="Nenhum"
                />
                <button
                    type="submit"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Criar região
                </button>
            </form>
        </div>
    </div>

    <Modal
        :open="editando !== null"
        title="Editar região"
        @close="editando = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarEdicao">
            <CampoTexto
                v-model="edicao.nome"
                label="Nome"
                :error="edicao.errors.nome"
            />
            <CampoSelect
                v-model="edicao.supervisor_membro_id"
                label="Supervisor"
                :opcoes="membros"
                rotulo-vazio="Nenhum"
                :error="edicao.errors.supervisor_membro_id"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="edicao.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>
</template>
