<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import { useSwal } from '@/composables/useSwal';
import patrimonio from '@/routes/patrimonio';

type Opcao = { value: string; label: string };

const props = defineProps<{
    categorias: {
        id: number;
        nome: string;
        tipo: string;
        vida_util_meses: number;
        ativa: boolean;
    }[];
    tipos: Opcao[];
    planos: Opcao[];
    configuracao: {
        alcada: string | null;
        plano_venda_id: string | null;
    } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patrimônio', href: '/patrimonio' },
            { title: 'Categorias', href: '#' },
        ],
    },
});

const { confirmDelete, toastError } = useSwal();
const form = useForm({
    nome: '',
    tipo: 'equipamento' as string | null,
    vida_util_meses: '120',
});
const config = useForm({
    alcada: Number(props.configuracao?.alcada ?? 1000),
    plano_venda_id: props.configuracao?.plano_venda_id ?? null,
});

function salvar(): void {
    form.post(patrimonio.categorias.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <Head title="Categorias" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Categorias e regras"
            eyebrow="Patrimônio"
            description="A vida útil alimenta a depreciação dos relatórios."
        />

        <section class="adm-card flex flex-col gap-3 p-5">
            <div
                v-for="item in categorias"
                :key="item.id"
                class="flex items-center justify-between text-sm"
                :class="{ 'opacity-50': !item.ativa }"
            >
                <span> {{ item.nome }}, {{ item.vida_util_meses }} meses </span>
                <button
                    type="button"
                    aria-label="Remover categoria"
                    class="text-destructive"
                    @click="
                        confirmDelete(
                            'Com bens, a categoria é só inativada.',
                            patrimonio.categorias.destroy.url(item.id),
                        )
                    "
                >
                    <Trash2 class="size-4" />
                </button>
            </div>
            <form
                class="grid items-end gap-3 sm:grid-cols-4"
                @submit.prevent="salvar"
            >
                <CampoTexto
                    v-model="form.nome"
                    label="Nome"
                    :error="form.errors.nome"
                />
                <CampoSelect
                    v-model="form.tipo"
                    label="Tipo"
                    :opcoes="tipos"
                    :rotulo-vazio="null"
                />
                <CampoTexto
                    v-model="form.vida_util_meses"
                    label="Vida útil (meses)"
                    type="number"
                    :error="form.errors.vida_util_meses"
                />
                <button
                    type="submit"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Adicionar
                </button>
            </form>
        </section>

        <form
            v-if="configuracao"
            class="adm-card grid items-end gap-3 p-5 sm:grid-cols-3"
            @submit.prevent="
                config.post(patrimonio.configuracao.url(), {
                    preserveScroll: true,
                })
            "
        >
            <div>
                <label class="field-label"
                    >Baixa com segunda pessoa acima de</label
                >
                <MoneyInput v-model="config.alcada" />
            </div>
            <CampoSelect
                v-model="config.plano_venda_id"
                label="Conta do plano para vendas"
                :opcoes="planos"
                rotulo-vazio="Outras receitas"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
            >
                Salvar
            </button>
        </form>
    </div>
</template>
