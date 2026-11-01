<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import { useSwal } from '@/composables/useSwal';
import ebd from '@/routes/ebd';

export type ClasseEditavel = {
    id: number;
    nome: string;
    congregacao_id: number;
    idade_minima: number | null;
    idade_maxima: number | null;
    ordem: number | null;
    ativa: boolean;
};

const props = defineProps<{
    open: boolean;
    classe?: ClasseEditavel;
    /** Congregação da nova classe; na edição vale a da própria classe. */
    congregacaoId?: number | null;
}>();

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const form = useForm({
    congregacao_id: null as number | null,
    nome: '',
    idade_minima: null as number | string | null,
    idade_maxima: null as number | string | null,
    ordem: 0 as number | string | null,
    ativa: true,
});

const rotuloDoBotao = computed(() => {
    if (props.classe) {
        return form.processing ? 'Salvando...' : 'Salvar alterações';
    }

    return form.processing ? 'Criando...' : 'Criar';
});

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        const c = props.classe;
        form.clearErrors();
        form.congregacao_id = c?.congregacao_id ?? props.congregacaoId ?? null;
        form.nome = c?.nome ?? '';
        form.idade_minima = c?.idade_minima ?? null;
        form.idade_maxima = c?.idade_maxima ?? null;
        form.ordem = c?.ordem ?? 0;
        form.ativa = c?.ativa ?? true;
    },
);

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (props.classe) {
        form.put(ebd.classes.update.url(props.classe.id), opcoes);

        return;
    }

    form.post(ebd.classes.store.url(), opcoes);
}
</script>

<template>
    <Modal
        :open="open"
        :title="classe ? 'Editar classe' : 'Nova classe'"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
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
                    <InputError :message="form.errors.idade_minima" />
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
                    <label class="field-label">Ordem</label>
                    <input
                        v-model.number="form.ordem"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                    <InputError :message="form.errors.ordem" />
                </div>
            </div>
            <CheckboxField
                v-if="classe"
                v-model="form.ativa"
                label="Classe ativa"
                :error="form.errors.ativa"
            />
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
                {{ rotuloDoBotao }}
            </button>
        </template>
    </Modal>
</template>
