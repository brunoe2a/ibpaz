<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import { useSwal } from '@/composables/useSwal';
import * as turmasRoutes from '@/routes/turmas-batismo';

export type TurmaEditavel = {
    id: number;
    nome: string;
    congregacao_id: number | null;
    data_inicio: string | null;
    data_fim: string | null;
    professor: string | null;
    status: string;
    observacoes: string | null;
};

const props = defineProps<{
    open: boolean;
    turma?: TurmaEditavel;
    congregacoes: OpcaoCongregacao[];
    status: { value: string; label: string }[];
}>();

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const form = useForm({
    congregacao_id: null as number | null,
    nome: '',
    data_inicio: null as string | null,
    data_fim: null as string | null,
    professor: null as string | null,
    status: 'aberta',
    observacoes: null as string | null,
});

const rotuloDoBotao = computed(() => {
    if (props.turma) {
        return form.processing ? 'Salvando...' : 'Salvar alterações';
    }

    return form.processing ? 'Criando...' : 'Criar turma';
});

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        const t = props.turma;
        form.clearErrors();
        form.congregacao_id = t?.congregacao_id ?? null;
        form.nome = t?.nome ?? '';
        form.data_inicio = t?.data_inicio ?? null;
        form.data_fim = t?.data_fim ?? null;
        form.professor = t?.professor ?? null;
        form.status = t?.status ?? 'aberta';
        form.observacoes = t?.observacoes ?? null;
    },
);

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (props.turma) {
        form.put(turmasRoutes.update.url(props.turma.id), opcoes);

        return;
    }

    form.post(turmasRoutes.store.url(), opcoes);
}
</script>

<template>
    <Modal
        :open="open"
        :title="turma ? 'Editar turma de batismo' : 'Nova turma de batismo'"
        eyebrow="Aulas e presença"
        max-width="lg"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome da turma"
                placeholder="Turma 2026.1"
                :error="form.errors.nome"
            />

            <div>
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                    class="mt-1"
                />
                <InputError :message="form.errors.congregacao_id" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoData
                    v-model="form.data_inicio"
                    label="Início"
                    :error="form.errors.data_inicio"
                />
                <CampoData
                    v-model="form.data_fim"
                    label="Término"
                    :error="form.errors.data_fim"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="form.professor"
                    label="Professor"
                    :error="form.errors.professor"
                />
                <CampoSelect
                    v-model="form.status"
                    label="Situação"
                    :opcoes="status"
                    :rotulo-vazio="null"
                    :error="form.errors.status"
                />
            </div>

            <CampoArea
                v-model="form.observacoes"
                label="Observações"
                :error="form.errors.observacoes"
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
