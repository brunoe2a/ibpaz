<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Pin, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import { hojeIso } from '@/lib/datas';
import CheckboxField from '@/components/CheckboxField.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import RichTextField from '@/components/RichTextField.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as recadosRoutes from '@/routes/recados';

type Recado = {
    id: number;
    titulo: string;
    corpo: string;
    fixado: boolean;
    congregacao_id: number | null;
    publico: { departamento_ids?: number[] } | null;
    leitores_count: number;
    inicio_em: string;
    fim_em: string | null;
};

const props = defineProps<{
    recados: {
        data: Recado[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    congregacoes: OpcaoCongregacao[];
    departamentos: { value: string; label: string }[];
    congregacao_padrao: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Recados', href: '/comunicacao/recados' }],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const barra = [
    ['bold', 'italic', 'underline'],
    [{ list: 'ordered' }, { list: 'bullet' }],
    ['link', 'image'],
    ['clean'],
];

const hoje = hojeIso();
const modal = ref(false);
const editando = ref<Recado | null>(null);
// O editor le o conteudo so ao montar: cada abertura precisa de uma instancia nova.
const chaveEditor = ref(0);

const form = useForm({
    titulo: '',
    corpo: null as string | null,
    congregacao_id: props.congregacao_padrao,
    departamento_ids: [] as number[],
    inicio_em: hoje as string | null,
    fim_em: null as string | null,
    fixado: false,
});

function abrir(recado: Recado | null): void {
    editando.value = recado;
    form.clearErrors();
    form.defaults({
        titulo: recado?.titulo ?? '',
        corpo: recado?.corpo ?? null,
        congregacao_id: recado?.congregacao_id ?? props.congregacao_padrao,
        departamento_ids: recado?.publico?.departamento_ids ?? [],
        inicio_em: recado?.inicio_em ?? hoje,
        fim_em: recado?.fim_em ?? null,
        fixado: recado?.fixado ?? false,
    });
    form.reset();
    chaveEditor.value += 1;
    modal.value = true;
}

function alternar(id: number, marcado: boolean): void {
    form.departamento_ids = marcado
        ? [...form.departamento_ids, id]
        : form.departamento_ids.filter((item) => item !== id);
}

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
        },
    };

    if (editando.value) {
        form.put(recadosRoutes.update.url(editando.value.id), opcoes);

        return;
    }

    form.post(recadosRoutes.store.url(), opcoes);
}

function excluir(recado: Recado): void {
    void confirmDelete(
        `O recado ${recado.titulo} será removido.`,
        recadosRoutes.destroy.url(recado.id),
        { preserveState: true },
    );
}
</script>

<template>
    <Head title="Recados" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Mural de "
            title-accent="recados"
            description="O que aparece no painel e no portal do membro."
        >
            <template #actions>
                <button
                    v-if="pode('comunicacao.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Novo recado
                </button>
            </template>
        </PageHero>

        <div class="flex flex-col gap-4">
            <article
                v-for="recado in recados.data"
                :key="recado.id"
                class="adm-card p-5"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="adm-title flex items-center gap-2 text-sm">
                            <Pin
                                v-if="recado.fixado"
                                class="size-3.5 text-primary"
                            />
                            {{ recado.titulo }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            De {{ formatarData(recado.inicio_em) }}
                            <template v-if="recado.fim_em">
                                até {{ formatarData(recado.fim_em) }}
                            </template>
                            · {{ recado.leitores_count }} leram
                        </p>
                    </div>
                    <div class="flex gap-1">
                        <button
                            v-if="pode('comunicacao.editar')"
                            type="button"
                            aria-label="Editar recado"
                            class="inline-grid size-8 place-items-center rounded-lg hover:bg-secondary"
                            @click="abrir(recado)"
                        >
                            <Pencil class="size-4" />
                        </button>
                        <button
                            v-if="pode('comunicacao.deletar')"
                            type="button"
                            aria-label="Remover recado"
                            class="inline-grid size-8 place-items-center rounded-lg text-destructive hover:bg-secondary"
                            @click="excluir(recado)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </div>
                </div>
                <!-- Sanitizado no servidor ao gravar (TextoRico). -->
                <div class="conteudo-rico mt-2" v-html="recado.corpo" />
            </article>

            <p
                v-if="recados.data.length === 0"
                class="adm-card py-12 text-center text-[13px] text-muted-foreground"
            >
                Nenhum recado publicado.
            </p>

            <Paginacao
                :links="recados.links"
                :de="recados.from"
                :ate="recados.to"
                :total="recados.total"
            />
        </div>
    </div>

    <Modal
        :open="modal"
        :title="editando ? 'Editar recado' : 'Novo recado'"
        max-width="2xl"
        @close="modal = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.titulo"
                label="Título"
                :error="form.errors.titulo"
            />
            <RichTextField
                :key="chaveEditor"
                v-model="form.corpo"
                label="Recado"
                :toolbar="barra"
                :error="form.errors.corpo"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <CampoData
                    v-model="form.inicio_em"
                    label="Publicar em"
                    :error="form.errors.inicio_em"
                />
                <CampoData
                    v-model="form.fim_em"
                    label="Sai do ar em"
                    :error="form.errors.fim_em"
                />
            </div>

            <div v-if="veTodasCongregacoes">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                    permitir-todas
                />
            </div>

            <div>
                <p class="field-label">Só para departamentos (opcional)</p>
                <div class="flex max-h-36 flex-col gap-2 overflow-y-auto">
                    <CheckboxField
                        v-for="departamento in departamentos"
                        :key="departamento.value"
                        :model-value="
                            form.departamento_ids.includes(
                                Number(departamento.value),
                            )
                        "
                        :label="departamento.label"
                        @update:model-value="
                            alternar(Number(departamento.value), $event)
                        "
                    />
                </div>
            </div>

            <CheckboxField v-model="form.fixado" label="Fixar no topo" />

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
