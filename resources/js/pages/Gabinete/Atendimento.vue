<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ListTodo, Printer } from 'lucide-vue-next';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import gabinete from '@/routes/gabinete';

const props = defineProps<{
    atendimento: {
        id: number;
        tipo: string;
        compartilhado: boolean;
        responsavel_presente: boolean;
        resumo: string | null;
        encaminhamentos: string | null;
        data: string;
        pessoa: string;
        autor: boolean;
    };
    tipos: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Atendimentos', href: '/gabinete/atendimentos' },
            { title: 'Registro', href: '#' },
        ],
    },
});

const { confirmAction, toastError } = useSwal();

const form = useForm({
    data_atendimento: props.atendimento.data,
    tipo: props.atendimento.tipo as string | null,
    responsavel_presente: props.atendimento.responsavel_presente,
    resumo: props.atendimento.resumo ?? '',
    encaminhamentos: props.atendimento.encaminhamentos ?? '',
    compartilhado: props.atendimento.compartilhado,
    confirmar_compartilhamento: false,
});

async function salvar(): Promise<void> {
    if (form.compartilhado && !props.atendimento.compartilhado) {
        const seguir = await confirmAction(
            'Compartilhar com a equipe pastoral?',
            'Todos os pastores vão poder ler este registro.',
            'Compartilhar',
        );

        if (!seguir) {
            form.compartilhado = false;

            return;
        }

        form.confirmar_compartilhamento = true;
    }

    form.put(gabinete.atendimentos.update.url(props.atendimento.id), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
    });
}

const modalTarefa = ref(false);
const tarefa = useForm({ titulo: '', prazo: null as string | null });

function criarTarefa(): void {
    tarefa.post(gabinete.atendimentos.tarefa.url(props.atendimento.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalTarefa.value = false;
            tarefa.reset();
        },
    });
}
</script>

<template>
    <Head title="Atendimento" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="atendimento.pessoa"
            :eyebrow="formatarData(atendimento.data)"
        >
            <template v-if="atendimento.autor" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                    @click="modalTarefa = true"
                >
                    <ListTodo class="size-4" />
                    Criar tarefa
                </button>
                <a
                    :href="gabinete.atendimentos.imprimir.url(atendimento.id)"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                >
                    <Printer class="size-4" />
                    Imprimir
                </a>
            </template>
        </PageHero>

        <form
            v-if="atendimento.autor"
            class="adm-card flex flex-col gap-4 p-5"
            @submit.prevent="salvar"
        >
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
            <CheckboxField
                v-model="form.responsavel_presente"
                label="Responsável presente"
                description="Marque quando a conversa foi com menor de idade."
            />
            <CheckboxField
                v-model="form.compartilhado"
                label="Compartilhar com a equipe pastoral"
                :error="form.errors.confirmar_compartilhamento"
            />
            <button
                type="submit"
                class="self-end rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Salvar
            </button>
        </form>

        <section v-else class="adm-card flex flex-col gap-3 p-5">
            <p class="adm-eyebrow">Compartilhado com a equipe</p>
            <p class="text-sm whitespace-pre-line">{{ atendimento.resumo }}</p>
            <p
                v-if="atendimento.encaminhamentos"
                class="text-sm whitespace-pre-line"
            >
                {{ atendimento.encaminhamentos }}
            </p>
        </section>
    </div>

    <Modal
        :open="modalTarefa"
        title="Criar tarefa"
        @close="modalTarefa = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="criarTarefa">
            <p class="text-sm text-muted-foreground">
                A tarefa sai deste registro sem levar nada do texto. Escreva um
                título que qualquer pessoa da equipe possa ler.
            </p>
            <CampoTexto
                v-model="tarefa.titulo"
                label="Título"
                :error="tarefa.errors.titulo"
            />
            <CampoData v-model="tarefa.prazo" label="Prazo" />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="tarefa.processing"
            >
                Criar
            </button>
        </form>
    </Modal>
</template>
