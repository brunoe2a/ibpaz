<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import patrimonio from '@/routes/patrimonio';

const props = defineProps<{
    inventarios: {
        id: number;
        nome: string;
        inicio: string;
        status: string;
        itens: number;
        pendentes: number;
    }[];
    opcoes: {
        congregacoes: { value: string; label: string }[];
        congregacao_padrao: number | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patrimônio', href: '/patrimonio' },
            { title: 'Inventários', href: '#' },
        ],
    },
});

const { toastError } = useSwal();
const form = useForm({
    congregacao_id: props.opcoes.congregacao_padrao?.toString() ?? null,
    nome: '',
});

function abrir(): void {
    form.post(patrimonio.inventarios.store.url(), {
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <Head title="Inventários" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Inventários"
            eyebrow="Patrimônio"
            description="Abrir um inventário fotografa os bens da congregação. Bem criado depois fica de fora."
        />

        <form
            class="adm-card grid items-end gap-3 p-5 sm:grid-cols-3"
            @submit.prevent="abrir"
        >
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoSelect
                v-model="form.congregacao_id"
                label="Congregação"
                :opcoes="opcoes.congregacoes"
                :rotulo-vazio="null"
                :error="form.errors.congregacao_id"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Abrir inventário
            </button>
        </form>

        <div class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Início</th>
                        <th>Faltam</th>
                        <th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in inventarios" :key="item.id">
                        <td>
                            <Link
                                :href="patrimonio.inventarios.show.url(item.id)"
                                class="font-medium text-primary"
                            >
                                {{ item.nome }}
                            </Link>
                        </td>
                        <td>{{ formatarData(item.inicio) }}</td>
                        <td>{{ item.pendentes }} de {{ item.itens }}</td>
                        <td>
                            <StatusTag
                                :tone="
                                    item.status === 'aberto'
                                        ? 'info'
                                        : 'success'
                                "
                            >
                                {{
                                    item.status === 'aberto'
                                        ? 'Aberto'
                                        : 'Concluído'
                                }}
                            </StatusTag>
                        </td>
                    </tr>
                    <tr v-if="inventarios.length === 0">
                        <td colspan="4" class="text-muted-foreground">
                            Nenhum inventário.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
