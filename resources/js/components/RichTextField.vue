<script setup lang="ts">
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';
import { computed, ref, useId } from 'vue';
import InputError from '@/components/InputError.vue';
import { useSwal } from '@/composables/useSwal';
import { store as guardarImagem } from '@/routes/comunicacao/imagens';

/**
 * Editor rico do projeto. Tela nenhuma usa o `QuillEditor` direto.
 *
 * A imagem sobe para o servidor, porque em base64 ela incharia o banco e o e-mail. O
 * HTML que sai daqui nao e confiavel: o backend sanitiza ao gravar (`TextoRico`).
 */
const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        label?: string;
        error?: string;
        /** Padrao: a barra completa. Tela que precisa de menos passa a propria lista. */
        toolbar?: unknown[];
    }>(),
    {
        toolbar: () => [
            ['bold', 'italic', 'underline', 'strike'],
            ['blockquote', 'code-block'],
            [{ header: 1 }, { header: 2 }],
            [{ list: 'ordered' }, { list: 'bullet' }],
            [{ script: 'sub' }, { script: 'super' }],
            [{ indent: '-1' }, { indent: '+1' }],
            [{ size: ['small', false, 'large', 'huge'] }],
            [{ header: [1, 2, 3, 4, 5, 6, false] }],
            [{ color: [] }, { background: [] }],
            [{ font: [] }],
            [{ align: [] }],
            ['link', 'image', 'video'],
            ['clean'],
        ],
    },
);

const emit = defineEmits<{ 'update:modelValue': [valor: string | null] }>();

const { toastError } = useSwal();
const id = useId();
const editor = ref<InstanceType<typeof QuillEditor> | null>(null);
const inicial = props.modelValue ?? '';

const opcoes = computed(() => ({
    modules: {
        toolbar: {
            container: props.toolbar,
            handlers: { image: escolherImagem },
        },
    },
}));

/**
 * `getSemanticHTML` entrega `<ul>` de verdade. O HTML cru do Quill 2 marca as listas
 * em atributos `data-list`, que a sanitizacao removeria.
 */
function aoMudar(): void {
    const quill = editor.value?.getQuill();

    if (!quill) {
        return;
    }

    const html = quill.getSemanticHTML().replace(/&nbsp;/g, ' ');

    emit(
        'update:modelValue',
        quill.getText().trim() === '' && !html.includes('<img') ? null : html,
    );
}

function escolherImagem(): void {
    const seletor = document.createElement('input');
    seletor.type = 'file';
    seletor.accept = 'image/*';
    seletor.onchange = () => {
        const arquivo = seletor.files?.[0];

        if (arquivo) {
            void enviarImagem(arquivo);
        }
    };
    seletor.click();
}

function cookieCsrf(): string {
    const valor = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1];

    return valor ? decodeURIComponent(valor) : '';
}

async function enviarImagem(arquivo: File): Promise<void> {
    const dados = new FormData();
    dados.append('imagem', arquivo);

    try {
        const resposta = await fetch(guardarImagem.url(), {
            method: 'POST',
            body: dados,
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': cookieCsrf(),
            },
        });

        if (!resposta.ok) {
            throw new Error(String(resposta.status));
        }

        const { url } = (await resposta.json()) as { url: string };
        const quill = editor.value?.getQuill();
        const posicao = quill?.getSelection(true)?.index ?? 0;

        quill?.insertEmbed(posicao, 'image', url, 'user');
    } catch {
        toastError('Não foi possível enviar a imagem.');
    }
}
</script>

<template>
    <div class="rich-text-field">
        <label v-if="label" :for="id" class="field-label">{{ label }}</label>
        <QuillEditor
            :id="id"
            ref="editor"
            theme="snow"
            :options="opcoes"
            :content="inicial"
            content-type="html"
            @text-change="aoMudar"
        />
        <InputError :message="error" />
    </div>
</template>

<style scoped>
.rich-text-field :deep(.ql-toolbar) {
    border: 1px solid var(--border);
    border-radius: 10px 10px 0 0;
    background: var(--card);
}

.rich-text-field :deep(.ql-editor) {
    min-height: 220px;
}

.rich-text-field :deep(.ql-container) {
    height: auto;
    border: 1px solid var(--border);
    border-top: 0;
    border-radius: 0 0 10px 10px;
    background: var(--card);
    color: var(--foreground);
    font-family: inherit;
    font-size: 14px;
}

.rich-text-field :deep(.ql-container:focus-within) {
    border-color: var(--ring);
    box-shadow: 0 0 0 3px color-mix(in oklab, var(--ring) 20%, transparent);
}

.rich-text-field :deep(.ql-editor.ql-blank::before) {
    color: var(--muted-foreground);
}

:global(.dark) .rich-text-field :deep(.ql-stroke) {
    stroke: var(--foreground);
}

:global(.dark) .rich-text-field :deep(.ql-fill) {
    fill: var(--foreground);
}

:global(.dark) .rich-text-field :deep(.ql-picker) {
    color: var(--foreground);
}

:global(.dark) .rich-text-field :deep(.ql-picker-options) {
    background: var(--card);
}
</style>
