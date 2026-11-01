<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import patrimonio from '@/routes/patrimonio';

type Opcao = { value: string; label: string };
type Item = {
    id: number;
    descricao: string;
    valor: string;
    data: string;
    documento: string | null;
    plano: string | null;
    fornecedor: string | null;
    congregacao_id: number;
};

const props = defineProps<{
    itens: Item[];
    opcoes: {
        categorias: Opcao[];
        setores: (Opcao & { congregacao_id: number })[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patrimônio', href: '/patrimonio' },
            { title: 'Tombamento', href: '#' },
        ],
    },
});

const { toastError } = useSwal();
const atual = ref<Item | null>(null);
const form = useForm({
    nome: '',
    categoria_id: null as string | null,
    setor_id: null as string | null,
    unidades: '1' as string | null,
});

const setores = computed(() =>
    props.opcoes.setores.filter(
        (setor) => setor.congregacao_id === atual.value?.congregacao_id,
    ),
);

function abrir(item: Item): void {
    form.reset();
    form.nome = item.descricao;
    atual.value = item;
}

function tombar(): void {
    if (atual.value) {
        form.post(patrimonio.tombamento.store.url(atual.value.id), {
            preserveScroll: true,
            onError: () => toastError('Confira os campos destacados.'),
            onSuccess: () => {
                atual.value = null;
            },
        });
    }
}
</script>

<template>
    <Head title="Tombamento" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Aguardando tombamento"
            eyebrow="Patrimônio"
            description="Compras em conta de imobilizado. Nada vira bem sem a sua confirmação."
        />

        <div class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Descrição</th>
                        <th>Fornecedor</th>
                        <th>Nota</th>
                        <th>Valor</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in itens" :key="item.id">
                        <td>{{ formatarData(item.data) }}</td>
                        <td>{{ item.descricao }}</td>
                        <td>{{ item.fornecedor ?? '—' }}</td>
                        <td>{{ item.documento ?? '—' }}</td>
                        <td>{{ formatarMoeda(item.valor) }}</td>
                        <td>
                            <button
                                type="button"
                                class="font-medium text-primary"
                                @click="abrir(item)"
                            >
                                Tombar
                            </button>
                        </td>
                    </tr>
                    <tr v-if="itens.length === 0">
                        <td colspan="6" class="text-muted-foreground">
                            Nenhuma compra aguardando.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal :open="atual !== null" title="Tombar compra" @close="atual = null">
        <form class="flex flex-col gap-4" @submit.prevent="tombar">
            <p class="text-sm text-muted-foreground">
                Valor da nota: {{ formatarMoeda(atual?.valor) }}. Com mais de
                uma unidade, o valor é dividido e a soma fecha com a nota.
            </p>
            <CampoTexto
                v-model="form.nome"
                label="Nome do bem"
                :error="form.errors.nome"
            />
            <CampoSelect
                v-model="form.categoria_id"
                label="Categoria"
                :opcoes="opcoes.categorias"
                rotulo-vazio="Escolha"
                :error="form.errors.categoria_id"
            />
            <CampoSelect
                v-model="form.setor_id"
                label="Setor"
                :opcoes="setores"
                rotulo-vazio="Escolha"
                :error="form.errors.setor_id"
            />
            <CampoTexto
                v-model="form.unidades"
                label="Unidades"
                type="number"
                :error="form.errors.unidades"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Confirmar
            </button>
        </form>
    </Modal>
</template>
