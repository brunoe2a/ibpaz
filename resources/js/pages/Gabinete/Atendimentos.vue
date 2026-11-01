<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Users } from 'lucide-vue-next';
import { ref } from 'vue';
import { hojeIso } from '@/lib/datas';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import PessoaSelect from '@/components/PessoaSelect.vue';
import type { PessoaEncontrada } from '@/components/PessoaSelect.vue';
import StatCard from '@/components/StatCard.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import gabinete from '@/routes/gabinete';

defineProps<{
    atendimentos: {
        data: {
            id: number;
            data: string;
            pessoa: string;
            tipo: string;
            compartilhado: boolean;
            meu: boolean;
        }[];
    };
    mes: Record<string, number>;
    tipos: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Gabinete', href: '/gabinete' },
            { title: 'Atendimentos', href: '#' },
        ],
    },
});

const { toastError } = useSwal();
const modal = ref(false);
const form = useForm({
    pessoa_tipo: null as string | null,
    pessoa_id: null as number | null,
    nome_livre: '',
    data_atendimento: hojeIso(),
    tipo: 'gabinete' as string | null,
    resumo: '',
    encaminhamentos: '',
});

function escolher(pessoa: PessoaEncontrada): void {
    form.pessoa_tipo = pessoa.tipo;
    form.pessoa_id = pessoa.id;
    form.nome_livre = pessoa.nome;
}

function salvar(): void {
    form.post(gabinete.atendimentos.store.url(), {
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <Head title="Atendimentos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Atendimentos"
            eyebrow="Gabinete"
            description="A lista mostra só nome e data. O texto abre um por vez, e cada abertura fica registrada."
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Novo atendimento
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                v-for="tipo in tipos"
                :key="tipo.value"
                :label="tipo.label"
                :value="String(mes[tipo.value] ?? 0)"
                :icon="Users"
            />
        </div>

        <div class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Pessoa</th>
                        <th>Tipo</th>
                        <th>Autoria</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in atendimentos.data" :key="item.id">
                        <td>{{ formatarData(item.data) }}</td>
                        <td>
                            <Link
                                :href="gabinete.atendimentos.show.url(item.id)"
                                class="font-medium text-primary"
                            >
                                {{ item.pessoa }}
                            </Link>
                        </td>
                        <td>{{ item.tipo }}</td>
                        <td>{{ item.meu ? 'Meu' : 'Compartilhado comigo' }}</td>
                    </tr>
                    <tr v-if="atendimentos.data.length === 0">
                        <td colspan="4" class="text-muted-foreground">
                            Nenhum atendimento registrado.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal
        :open="modal"
        title="Novo atendimento"
        max-width="2xl"
        @close="modal = false"
    >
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
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoData
                    v-model="form.data_atendimento"
                    label="Data"
                    :error="form.errors.data_atendimento"
                />
                <CampoSelect
                    v-model="form.tipo"
                    label="Tipo"
                    :opcoes="tipos"
                    :rotulo-vazio="null"
                />
            </div>
            <CampoArea
                v-model="form.resumo"
                label="Resumo"
                :error="form.errors.resumo"
            />
            <CampoArea
                v-model="form.encaminhamentos"
                label="Encaminhamentos"
                :error="form.errors.encaminhamentos"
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
