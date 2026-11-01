<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import infantil from '@/routes/infantil';

type Sala = {
    id: number;
    congregacao_id: number;
    nome: string;
    idade_minima: number;
    idade_maxima: number;
    capacidade: number | null;
    setor_id: number | null;
    ativa: boolean;
};

const props = defineProps<{
    salas: Sala[];
    setores: { value: string; label: string }[];
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Infantil', href: '/infantil' },
            { title: 'Salas', href: '/infantil/salas' },
        ],
    },
});

const { veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const modal = ref(false);
const emEdicao = ref<Sala | null>(null);
const form = useForm({
    congregacao_id: props.congregacao_padrao,
    nome: '',
    idade_minima: 0,
    idade_maxima: 3,
    capacidade: null as number | null,
    setor_id: null as string | null,
    ativa: true,
});

function abrir(sala: Sala | null): void {
    emEdicao.value = sala;
    form.reset();
    form.clearErrors();

    if (sala) {
        form.congregacao_id = sala.congregacao_id;
        form.nome = sala.nome;
        form.idade_minima = sala.idade_minima;
        form.idade_maxima = sala.idade_maxima;
        form.capacidade = sala.capacidade;
        form.setor_id = sala.setor_id?.toString() ?? null;
        form.ativa = sala.ativa;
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
        form.put(infantil.salas.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(infantil.salas.store.url(), opcoes);
    }
}
</script>

<template>
    <Head title="Salas" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Sa"
            title-accent="las"
            description="A idade sugere a sala no check-in."
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Nova sala
                </button>
            </template>
        </PageHero>

        <section class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Sala</th>
                        <th>Idade</th>
                        <th>Capacidade</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="sala in salas"
                        :key="sala.id"
                        :class="{ 'opacity-50': !sala.ativa }"
                    >
                        <td class="font-medium">
                            <Link
                                :href="infantil.salas.show.url(sala.id)"
                                class="hover:underline"
                            >
                                {{ sala.nome }}
                            </Link>
                        </td>
                        <td>
                            {{ sala.idade_minima }} a {{ sala.idade_maxima }}
                        </td>
                        <td>{{ sala.capacidade ?? 'Sem limite' }}</td>
                        <td class="text-right">
                            <button
                                type="button"
                                aria-label="Editar sala"
                                @click="abrir(sala)"
                            >
                                <Pencil class="size-4" />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="salas.length === 0">
                        <td
                            colspan="4"
                            class="py-12 text-center text-[13px] text-muted-foreground"
                        >
                            Cadastre a primeira sala.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <Modal
        :open="modal"
        :title="emEdicao ? 'Editar sala' : 'Nova sala'"
        @close="modal = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div v-if="veTodasCongregacoes && !emEdicao">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                />
            </div>
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="field-label">Idade mínima</label>
                    <input
                        v-model.number="form.idade_minima"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                </div>
                <div>
                    <label class="field-label">Idade máxima</label>
                    <input
                        v-model.number="form.idade_maxima"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                    <InputError :message="form.errors.idade_maxima" />
                </div>
                <div>
                    <label class="field-label">Capacidade</label>
                    <input
                        v-model.number="form.capacidade"
                        type="number"
                        min="1"
                        class="field-input"
                    />
                </div>
            </div>
            <CampoSelect
                v-model="form.setor_id"
                label="Setor"
                :opcoes="setores"
                rotulo-vazio="Nenhum"
                :error="form.errors.setor_id"
            />
            <CheckboxField v-model="form.ativa" label="Sala ativa" />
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
