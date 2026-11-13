<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import ArquivoField from '@/components/ArquivoField.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import { useSwal } from '@/composables/useSwal';
import banners from '@/routes/site/banners';

export type BannerEditavel = {
    id: number;
    rotulo: string | null;
    titulo: string;
    texto: string | null;
    botao_texto: string | null;
    botao_url: string | null;
    imagem_url: string | null;
    ordem: number;
    ativo: boolean;
    inicio_em: string | null;
    fim_em: string | null;
};

const props = defineProps<{
    open: boolean;
    banner: BannerEditavel | null;
    congregacaoId: number;
}>();

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const form = useForm({
    congregacao_id: 0,
    rotulo: '',
    titulo: '',
    texto: '',
    botao_texto: '',
    botao_url: '',
    imagem: null as File | null,
    ordem: '0',
    ativo: true,
    inicio_em: null as string | null,
    fim_em: null as string | null,
});

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        const b = props.banner;

        form.clearErrors();
        form.congregacao_id = props.congregacaoId;
        form.rotulo = b?.rotulo ?? '';
        form.titulo = b?.titulo ?? '';
        form.texto = b?.texto ?? '';
        form.botao_texto = b?.botao_texto ?? '';
        form.botao_url = b?.botao_url ?? '';
        form.imagem = null;
        form.ordem = String(b?.ordem ?? 0);
        form.ativo = b?.ativo ?? true;
        form.inicio_em = b?.inicio_em ?? null;
        form.fim_em = b?.fim_em ?? null;
    },
);

function salvar(): void {
    const opcoes = {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (props.banner) {
        // Arquivo não vai em PUT multipart: POST com o método no corpo. O
        // banner não troca de congregação, então ela não segue na edição.
        form.transform((dados) => ({
            ...dados,
            congregacao_id: undefined,
            _method: 'put',
        })).post(banners.update.url(props.banner.id), opcoes);

        return;
    }

    form.transform((dados) => dados).post(banners.store.url(), opcoes);
}
</script>

<template>
    <Modal
        :open="open"
        eyebrow="Site"
        :title="banner ? 'Editar banner' : 'Novo banner'"
        max-width="2xl"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="form.rotulo"
                    label="Rótulo (opcional)"
                    placeholder="Culto de domingo"
                    :error="form.errors.rotulo"
                />
                <CampoTexto
                    v-model="form.titulo"
                    label="Título"
                    :error="form.errors.titulo"
                />
            </div>
            <CampoArea
                v-model="form.texto"
                label="Texto (opcional)"
                :error="form.errors.texto"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoTexto
                    v-model="form.botao_texto"
                    label="Texto do botão (opcional)"
                    placeholder="Saiba mais"
                    :error="form.errors.botao_texto"
                />
                <CampoTexto
                    v-model="form.botao_url"
                    label="Link do botão (opcional)"
                    placeholder="https://... ou /eventos"
                    :error="form.errors.botao_url"
                />
            </div>

            <div>
                <label class="field-label">
                    Imagem{{ banner ? ' (envie outra para trocar)' : '' }}
                </label>
                <img
                    v-if="banner?.imagem_url"
                    :src="banner.imagem_url"
                    alt="Imagem atual do banner"
                    class="mt-1 mb-2 h-28 rounded-[10px] border border-border object-cover"
                />
                <ArquivoField
                    accept="image/*"
                    class="mt-1"
                    texto="Escolher imagem"
                    dica="JPG, PNG ou WebP de até 8 MB"
                    :selecionados="form.imagem"
                    @change="
                        form.imagem =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <InputError :message="form.errors.imagem" />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <CampoTexto
                    v-model="form.ordem"
                    label="Ordem"
                    type="number"
                    dica="Menor número aparece primeiro."
                    :error="form.errors.ordem"
                />
                <CampoData
                    v-model="form.inicio_em"
                    label="Mostrar a partir de"
                    :error="form.errors.inicio_em"
                />
                <CampoData
                    v-model="form.fim_em"
                    label="Mostrar até"
                    :error="form.errors.fim_em"
                />
            </div>

            <CheckboxField
                v-model="form.ativo"
                label="No ar"
                description="Desmarque para esconder o banner sem apagar."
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
                {{ banner ? 'Salvar alterações' : 'Cadastrar banner' }}
            </button>
        </template>
    </Modal>
</template>
