<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import ArquivoField from '@/components/ArquivoField.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import { useSwal } from '@/composables/useSwal';
import pg from '@/routes/pg';

export type TemaEditavel = {
    id: number;
    data: string;
    titulo: string;
    material_url: string | null;
    material_antes_url: string | null;
    material_depois_url: string | null;
};

const props = defineProps<{
    open: boolean;
    tema: TemaEditavel | null;
    congregacaoId: number | null;
}>();

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const form = useForm({
    congregacao_id: null as number | null,
    data_tema: null as string | null,
    titulo: '',
    material: null as File | null,
    material_antes: null as File | null,
    material_depois: null as File | null,
});

const campos = [
    { chave: 'material', rotulo: 'Material da semana', url: 'material_url' },
    {
        chave: 'material_antes',
        rotulo: 'Material PRÉ (antes da reunião)',
        url: 'material_antes_url',
    },
    {
        chave: 'material_depois',
        rotulo: 'Material PÓS (depois da reunião)',
        url: 'material_depois_url',
    },
] as const;

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        form.reset();
        form.clearErrors();
        form.congregacao_id = props.congregacaoId;
        form.data_tema = props.tema?.data ?? null;
        form.titulo = props.tema?.titulo ?? '';
    },
);

function salvar(): void {
    const opcoes = {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (props.tema) {
        // PUT não leva arquivo em multipart: vai por POST com o método no corpo.
        form.transform((dados) => ({ ...dados, _method: 'put' })).post(
            pg.temas.update.url(props.tema.id),
            opcoes,
        );

        return;
    }

    form.transform((dados) => dados).post(pg.temas.store.url(), opcoes);
}
</script>

<template>
    <Modal
        :open="open"
        :title="tema ? 'Editar tema' : 'Novo tema'"
        max-width="2xl"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoData
                    v-model="form.data_tema"
                    label="Data"
                    :error="form.errors.data_tema"
                />
                <CampoTexto
                    v-model="form.titulo"
                    label="Título"
                    :error="form.errors.titulo"
                />
            </div>
            <div v-for="campo in campos" :key="campo.chave">
                <label class="field-label">{{ campo.rotulo }}</label>
                <ArquivoField
                    accept="application/pdf"
                    class="mt-1"
                    texto="Escolher PDF"
                    dica="PDF de até 20 MB"
                    :selecionados="form[campo.chave]"
                    @change="
                        form[campo.chave] =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <a
                    v-if="tema?.[campo.url]"
                    :href="tema[campo.url] ?? undefined"
                    class="mt-1 inline-block text-[13px] font-medium text-primary"
                >
                    Ver o arquivo atual
                </a>
                <InputError :message="form.errors[campo.chave]" />
            </div>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="emit('close')"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="form.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvar"
            >
                {{ tema ? 'Salvar alterações' : 'Publicar tema' }}
            </button>
        </template>
    </Modal>
</template>
