<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ExternalLink, Paperclip, Pencil, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import CamposDaTarefa from '@/components/tarefas/CamposDaTarefa.vue';
import type { OpcoesDaTarefa } from '@/components/tarefas/CamposDaTarefa.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as tarefasRoutes from '@/routes/tarefas';
import * as anexosRoutes from '@/routes/tarefas/anexos';
import * as comentariosRoutes from '@/routes/tarefas/comentarios';
import * as itensRoutes from '@/routes/tarefas/itens';

const props = defineProps<{
    tarefa: {
        id: number;
        titulo: string;
        descricao: string | null;
        tipo: string;
        status: string;
        status_rotulo: string;
        status_tom: string;
        prioridade: string;
        prioridade_rotulo: string;
        prazo: string | null;
        atrasada: boolean;
        responsavel_id: number | null;
        responsavel_nome: string | null;
        departamento_id: number | null;
        departamento_nome: string | null;
        congregacao_id: number;
        autor_nome: string | null;
        pode_editar: boolean;
        origem_url: string | null;
        itens: { id: number; descricao: string; feito: boolean }[];
        anexos: { id: number; nome_original: string }[];
    };
    historico: {
        chave: string;
        titulo: string;
        texto: string | null;
        data: string | null;
    }[];
    opcoes: OpcoesDaTarefa;
    colunas: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tarefas', href: '/tarefas' },
            { title: 'Detalhes', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmAction, confirmDelete, toastError } = useSwal();

const pendentes = computed(
    () => props.tarefa.itens.filter((item) => !item.feito).length,
);

async function mudarStatus(status: string | null): Promise<void> {
    if (!status || status === props.tarefa.status) {
        return;
    }

    if (status === 'concluida' && pendentes.value > 0) {
        const seguir = await confirmAction(
            'Concluir mesmo assim?',
            `Ainda há ${pendentes.value} item(ns) pendente(s) na lista.`,
            'Concluir',
        );

        if (!seguir) {
            return;
        }
    }

    router.post(
        tarefasRoutes.status.url(props.tarefa.id),
        { status },
        { preserveScroll: true },
    );
}

const novoItem = useForm({ descricao: '' });

function adicionarItem(): void {
    novoItem.post(itensRoutes.store.url(props.tarefa.id), {
        preserveScroll: true,
        onSuccess: () => novoItem.reset(),
    });
}

function alternar(id: number): void {
    router.post(
        itensRoutes.alternar.url({ tarefa: props.tarefa.id, item: id }),
        {},
        { preserveScroll: true },
    );
}

const comentario = useForm({ texto: '' });

function comentar(): void {
    comentario.post(comentariosRoutes.store.url(props.tarefa.id), {
        preserveScroll: true,
        onSuccess: () => comentario.reset(),
    });
}

function anexar(evento: Event): void {
    const arquivo = (evento.target as HTMLInputElement).files?.[0];

    if (arquivo) {
        router.post(
            anexosRoutes.store.url(props.tarefa.id),
            { arquivo },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: () => toastError('Envie PDF ou imagem de até 10 MB.'),
            },
        );
    }
}

const modalEditar = ref(false);

const form = useForm({
    congregacao_id: props.tarefa.congregacao_id,
    titulo: props.tarefa.titulo,
    descricao: props.tarefa.descricao,
    tipo: props.tarefa.tipo as string | null,
    prioridade: props.tarefa.prioridade as string | null,
    prazo: props.tarefa.prazo,
    responsavel_id: props.tarefa.responsavel_id?.toString() ?? null,
    departamento_id: props.tarefa.departamento_id?.toString() ?? null,
});

function salvar(): void {
    form.put(tarefasRoutes.update.url(props.tarefa.id), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modalEditar.value = false;
        },
    });
}

function excluir(): void {
    void confirmDelete(
        'A tarefa será removida.',
        tarefasRoutes.destroy.url(props.tarefa.id),
    );
}

function quando(valor: string | null): string {
    return valor ? new Date(valor).toLocaleString('pt-BR') : '';
}
</script>

<template>
    <Head :title="tarefa.titulo" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero :title="tarefa.titulo" eyebrow="Tarefa">
            <template #actions>
                <StatusTag :tone="tarefa.status_tom">
                    {{ tarefa.status_rotulo }}
                </StatusTag>
            </template>
        </PageHero>

        <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
            <div class="flex flex-col gap-6">
                <section class="adm-card flex flex-col gap-3 p-5">
                    <p
                        v-if="tarefa.descricao"
                        class="text-sm whitespace-pre-line"
                    >
                        {{ tarefa.descricao }}
                    </p>
                    <Link
                        v-if="tarefa.origem_url"
                        :href="tarefa.origem_url"
                        class="inline-flex items-center gap-2 text-sm font-medium text-primary"
                    >
                        <ExternalLink class="size-4" />
                        Ver registro de origem
                    </Link>

                    <p class="adm-eyebrow mt-2">Lista de verificação</p>
                    <CheckboxField
                        v-for="item in tarefa.itens"
                        :key="item.id"
                        :model-value="item.feito"
                        :label="item.descricao"
                        :disabled="!tarefa.pode_editar"
                        @update:model-value="alternar(item.id)"
                    />
                    <form
                        v-if="tarefa.pode_editar"
                        class="flex gap-2"
                        @submit.prevent="adicionarItem"
                    >
                        <input
                            v-model="novoItem.descricao"
                            type="text"
                            placeholder="Novo item"
                            class="field-input"
                        />
                        <button
                            type="submit"
                            class="rounded-[10px] border border-border px-3 text-sm font-medium"
                        >
                            Adicionar
                        </button>
                    </form>
                </section>

                <section class="adm-card flex flex-col gap-3 p-5">
                    <p class="adm-eyebrow">Linha do tempo</p>
                    <form
                        class="flex flex-col gap-2"
                        @submit.prevent="comentar"
                    >
                        <textarea
                            v-model="comentario.texto"
                            rows="2"
                            placeholder="Escreva um comentário"
                            class="field-input"
                        />
                        <button
                            type="submit"
                            class="self-end rounded-[10px] bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-60"
                            :disabled="comentario.processing"
                        >
                            Comentar
                        </button>
                    </form>

                    <ol class="flex flex-col gap-3">
                        <li
                            v-for="item in historico"
                            :key="item.chave"
                            class="border-l-2 border-border pl-4"
                        >
                            <p class="text-sm font-medium">{{ item.titulo }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ quando(item.data) }}
                            </p>
                            <p
                                v-if="item.texto"
                                class="text-sm whitespace-pre-line"
                            >
                                {{ item.texto }}
                            </p>
                        </li>
                    </ol>
                </section>
            </div>

            <section class="adm-card flex flex-col gap-4 self-start p-5">
                <CampoSelect
                    v-if="tarefa.pode_editar"
                    :model-value="tarefa.status"
                    label="Status"
                    :opcoes="colunas"
                    :rotulo-vazio="null"
                    @update:model-value="mudarStatus"
                />

                <dl class="flex flex-col gap-3 text-sm">
                    <div>
                        <dt class="adm-eyebrow">Responsável</dt>
                        <dd>{{ tarefa.responsavel_nome ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Prazo</dt>
                        <dd :class="{ 'text-destructive': tarefa.atrasada }">
                            {{ formatarData(tarefa.prazo) || '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Prioridade</dt>
                        <dd>{{ tarefa.prioridade_rotulo }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Departamento</dt>
                        <dd>{{ tarefa.departamento_nome ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Criada por</dt>
                        <dd>{{ tarefa.autor_nome ?? '—' }}</dd>
                    </div>
                </dl>

                <div class="border-t border-border pt-4">
                    <p class="adm-eyebrow mb-2">Anexos</p>
                    <ul class="flex flex-col gap-1 text-sm">
                        <li v-for="anexo in tarefa.anexos" :key="anexo.id">
                            <a
                                :href="
                                    anexosRoutes.baixar.url({
                                        tarefa: tarefa.id,
                                        anexo: anexo.id,
                                    })
                                "
                                class="break-all text-primary"
                            >
                                {{ anexo.nome_original }}
                            </a>
                        </li>
                    </ul>
                    <label
                        v-if="tarefa.pode_editar && tarefa.anexos.length < 6"
                        class="mt-2 inline-flex cursor-pointer items-center gap-2 text-sm font-medium"
                    >
                        <Paperclip class="size-4" />
                        Anexar arquivo
                        <input
                            type="file"
                            accept=".pdf,image/*"
                            class="sr-only"
                            @change="anexar"
                        />
                    </label>
                </div>

                <div class="flex flex-col gap-2 border-t border-border pt-4">
                    <button
                        v-if="tarefa.pode_editar"
                        type="button"
                        class="inline-flex items-center gap-2 text-sm font-medium hover:text-primary"
                        @click="modalEditar = true"
                    >
                        <Pencil class="size-4" />
                        Editar tarefa
                    </button>
                    <button
                        v-if="pode('tarefas.deletar')"
                        type="button"
                        class="inline-flex items-center gap-2 text-sm font-medium text-destructive"
                        @click="excluir"
                    >
                        <Trash2 class="size-4" />
                        Remover tarefa
                    </button>
                </div>
            </section>
        </div>
    </div>

    <Modal
        :open="modalEditar"
        title="Editar tarefa"
        max-width="2xl"
        @close="modalEditar = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CamposDaTarefa :form="form" :opcoes="opcoes" />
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
