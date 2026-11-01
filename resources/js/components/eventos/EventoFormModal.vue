<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import { useSwal } from '@/composables/useSwal';
import { hojeIso } from '@/lib/datas';
import * as eventosRoutes from '@/routes/eventos';

type EventoEditavel = {
    id: number;
    congregacao_id: number | null;
    nome: string;
    data_inicio: string;
    data_fim: string;
    local: string | null;
    departamento_id: number | string | null;
    descricao: string | null;
    status: string;
    valor_inscricao: number | string;
    vagas: number | null;
};

const props = defineProps<{
    open: boolean;
    evento?: EventoEditavel;
    congregacoes: OpcaoCongregacao[];
    departamentos: { value: string; label: string }[];
    status: { value: string; label: string }[];
}>();

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const form = useForm({
    congregacao_id: null as number | null,
    nome: '',
    data_inicio: '',
    data_fim: '',
    local: null as string | null,
    departamento_id: null as string | null,
    descricao: null as string | null,
    status: 'planejamento',
    valor_inscricao: 0 as number | string,
    vagas: null as number | string | null,
});

const rotuloDoBotao = computed(() => {
    if (props.evento) {
        return form.processing ? 'Salvando...' : 'Salvar alterações';
    }

    return form.processing ? 'Criando...' : 'Criar evento';
});

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        const e = props.evento;
        form.clearErrors();
        form.congregacao_id = e?.congregacao_id ?? null;
        form.nome = e?.nome ?? '';
        form.data_inicio = e?.data_inicio ?? hojeIso();
        form.data_fim = e?.data_fim ?? hojeIso();
        form.local = e?.local ?? null;
        form.departamento_id =
            e?.departamento_id != null ? String(e.departamento_id) : null;
        form.descricao = e?.descricao ?? null;
        form.status = e?.status ?? 'planejamento';
        form.valor_inscricao = e?.valor_inscricao ?? 0;
        form.vagas = e?.vagas ?? null;
    },
);

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (props.evento) {
        form.put(eventosRoutes.update.url(props.evento.id), opcoes);

        return;
    }

    form.post(eventosRoutes.store.url(), opcoes);
}
</script>

<template>
    <Modal
        :open="open"
        :title="evento ? 'Editar evento' : 'Novo evento'"
        eyebrow="Agenda da igreja"
        max-width="2xl"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome do evento"
                placeholder="Congresso de Jovens 2026"
                :error="form.errors.nome"
            />

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="field-label">Congregação</label>
                    <CongregacaoSelect
                        v-model="form.congregacao_id"
                        :congregacoes="congregacoes"
                        class="mt-1"
                    />
                    <InputError :message="form.errors.congregacao_id" />
                </div>
                <div>
                    <label class="field-label" for="evento-inicio"
                        >Início</label
                    >
                    <input
                        id="evento-inicio"
                        v-model="form.data_inicio"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.data_inicio" />
                </div>
                <div>
                    <label class="field-label" for="evento-fim">Término</label>
                    <input
                        id="evento-fim"
                        v-model="form.data_fim"
                        type="date"
                        class="field-input mt-1"
                    />
                    <InputError :message="form.errors.data_fim" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="form.local"
                    label="Local"
                    :error="form.errors.local"
                />
                <CampoSelect
                    v-model="form.departamento_id"
                    label="Departamento promotor"
                    :opcoes="departamentos"
                    rotulo-vazio="Nenhum"
                    :error="form.errors.departamento_id"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <CampoSelect
                    v-model="form.status"
                    label="Situação"
                    :opcoes="status"
                    :rotulo-vazio="null"
                    :error="form.errors.status"
                />
                <div>
                    <label class="field-label" for="evento-valor">
                        Valor da inscrição
                    </label>
                    <input
                        id="evento-valor"
                        v-model="form.valor_inscricao"
                        type="number"
                        step="0.01"
                        min="0"
                        class="field-input mt-1"
                    />
                    <p class="mt-1 text-[11.5px] text-muted-foreground">
                        0 = evento gratuito.
                    </p>
                    <InputError :message="form.errors.valor_inscricao" />
                </div>
                <div>
                    <label class="field-label" for="evento-vagas">Vagas</label>
                    <input
                        id="evento-vagas"
                        v-model="form.vagas"
                        type="number"
                        min="1"
                        class="field-input mt-1"
                        placeholder="Sem limite"
                    />
                    <InputError :message="form.errors.vagas" />
                </div>
            </div>

            <CampoArea
                v-model="form.descricao"
                label="Descrição"
                :error="form.errors.descricao"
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
