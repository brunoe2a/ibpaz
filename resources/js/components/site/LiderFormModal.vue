<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import ArquivoField from '@/components/ArquivoField.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import SearchableSelect from '@/components/ui/searchable-select/SearchableSelect.vue';
import { useSwal } from '@/composables/useSwal';
import lideranca from '@/routes/site/lideranca';

export type LiderEditavel = {
    id: number;
    membro_id: number | null;
    nome: string;
    cargo: string;
    descricao: string | null;
    foto_url: string | null;
    instagram: string | null;
    ordem: number;
    ativo: boolean;
};

export type MembroDoSite = {
    value: string;
    label: string;
    congregacao_id: number;
};

const props = defineProps<{
    open: boolean;
    lider: LiderEditavel | null;
    congregacaoId: number;
    membros: MembroDoSite[];
}>();

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const form = useForm({
    congregacao_id: 0,
    membro_id: '',
    nome: '',
    cargo: '',
    descricao: '',
    foto: null as File | null,
    instagram: '',
    ordem: '0',
    ativo: true,
});

const opcoesMembros = computed(() =>
    props.membros.filter((m) => m.congregacao_id === props.congregacaoId),
);

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        const l = props.lider;

        form.clearErrors();
        form.congregacao_id = props.congregacaoId;
        form.membro_id = l?.membro_id ? String(l.membro_id) : '';
        form.nome = l?.nome ?? '';
        form.cargo = l?.cargo ?? '';
        form.descricao = l?.descricao ?? '';
        form.foto = null;
        form.instagram = l?.instagram ? `@${l.instagram}` : '';
        form.ordem = String(l?.ordem ?? 0);
        form.ativo = l?.ativo ?? true;
    },
);

function salvar(): void {
    const opcoes = {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (props.lider) {
        // Mesmo caminho do banner: arquivo por POST com o método no corpo e
        // sem congregação, que o líder já tem.
        form.transform((dados) => ({
            ...dados,
            congregacao_id: undefined,
            _method: 'put',
        })).post(lideranca.update.url(props.lider.id), opcoes);

        return;
    }

    form.transform((dados) => dados).post(lideranca.store.url(), opcoes);
}
</script>

<template>
    <Modal
        :open="open"
        eyebrow="Site"
        :title="lider ? 'Editar líder' : 'Novo líder'"
        max-width="2xl"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="form.nome"
                    label="Nome"
                    :error="form.errors.nome"
                />
                <CampoTexto
                    v-model="form.cargo"
                    label="Cargo"
                    placeholder="Pastor presidente"
                    :error="form.errors.cargo"
                />
            </div>
            <CampoArea
                v-model="form.descricao"
                label="Descrição (opcional)"
                :error="form.errors.descricao"
            />

            <div>
                <label class="field-label">Foto (opcional)</label>
                <img
                    v-if="lider?.foto_url"
                    :src="lider.foto_url"
                    alt="Foto atual"
                    class="mt-1 mb-2 size-24 rounded-[10px] border border-border object-cover"
                />
                <ArquivoField
                    accept="image/*"
                    class="mt-1"
                    texto="Escolher foto"
                    dica="JPG, PNG ou WebP de até 8 MB"
                    :selecionados="form.foto"
                    @change="
                        form.foto =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <InputError :message="form.errors.foto" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="form.instagram"
                    label="Instagram (opcional)"
                    placeholder="@usuario"
                    maxlength="31"
                    :error="form.errors.instagram"
                />
                <CampoTexto
                    v-model="form.ordem"
                    label="Ordem"
                    type="number"
                    dica="Menor número aparece primeiro."
                    :error="form.errors.ordem"
                />
            </div>

            <div>
                <label class="field-label">Membro da igreja (opcional)</label>
                <div class="mt-1">
                    <SearchableSelect
                        v-model="form.membro_id"
                        :options="opcoesMembros"
                        placeholder="Sem vínculo com um membro"
                        allow-empty
                        empty-label="Sem vínculo com um membro"
                    />
                </div>
                <InputError :message="form.errors.membro_id" />
            </div>

            <CheckboxField
                v-model="form.ativo"
                label="No ar"
                description="Desmarque para esconder o líder sem apagar."
                :error="form.errors.ativo"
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
                {{ lider ? 'Salvar alterações' : 'Cadastrar líder' }}
            </button>
        </template>
    </Modal>
</template>
