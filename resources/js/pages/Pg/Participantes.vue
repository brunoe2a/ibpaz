<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import type { Opcao } from '@/lib/opcoes';
import pg from '@/routes/pg';

type Participante = {
    id: number;
    nome: string | null;
    tipo: string;
    pg: { id: number; nome: string } | null;
    entrada: string;
    ultima_reuniao: string | null;
    ausente: boolean;
    ve_observacao: boolean;
    observacoes: string | null;
};

const props = defineProps<{
    participantes: {
        data: Participante[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: {
        busca: string;
        congregacao_id: string;
        pequeno_grupo_id: string;
    };
    congregacoes: OpcaoCongregacao[];
    grupos: Opcao[];
    dias_sem_reuniao: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Participantes', href: '/pgs/participantes' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();
const { filtros, limpar } = useFiltrosListagem(pg.participantes.index.url(), {
    ...props.filtros,
});

const editando = ref<Participante | null>(null);
const form = useForm({ observacoes: null as string | null });

function abrir(participante: Participante): void {
    form.clearErrors();
    form.observacoes = participante.observacoes;
    editando.value = participante;
}

function salvar(): void {
    if (!editando.value) {
        return;
    }

    form.put(pg.participantes.observacao.url(editando.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            editando.value = null;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <Head title="Participantes dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Partici"
            title-accent="pantes"
            :description="`Em destaque, quem passou de ${dias_sem_reuniao} dias sem aparecer em reunião.`"
        />

        <section class="adm-card overflow-hidden">
            <div
                class="flex flex-col gap-3 border-b border-[color:var(--border-soft)] p-4 xl:flex-row xl:items-center"
            >
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por nome..."
                        class="field-input pl-9"
                    />
                </div>
                <div v-if="veTodasCongregacoes" class="xl:w-52">
                    <CongregacaoSelect
                        :model-value="Number(filtros.congregacao_id) || null"
                        :congregacoes="congregacoes"
                        @update:model-value="
                            filtros.congregacao_id = String($event ?? '')
                        "
                    />
                </div>
                <div class="xl:w-56">
                    <SearchableSelect
                        v-model="filtros.pequeno_grupo_id"
                        :options="grupos"
                        allow-empty
                        empty-label="Todos os PGs"
                        placeholder="Todos os PGs"
                    />
                </div>
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="limpar"
                >
                    Limpar
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>PG</th>
                            <th>Entrada</th>
                            <th>Última reunião</th>
                            <th>Observação</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="participante in participantes.data"
                            :key="participante.id"
                        >
                            <td class="font-medium">
                                {{ participante.nome ?? 'Cadastro removido' }}
                                <span
                                    class="block text-[12px] font-normal text-muted-foreground"
                                >
                                    {{ participante.tipo }}
                                </span>
                            </td>
                            <td>
                                <Link
                                    v-if="participante.pg"
                                    :href="pg.show.url(participante.pg.id)"
                                    class="hover:text-primary"
                                >
                                    {{ participante.pg.nome }}
                                </Link>
                            </td>
                            <td>{{ formatarData(participante.entrada) }}</td>
                            <td>
                                <StatusTag
                                    v-if="participante.ausente"
                                    tone="warning"
                                >
                                    {{
                                        participante.ultima_reuniao
                                            ? formatarData(
                                                  participante.ultima_reuniao,
                                              )
                                            : 'Nenhuma'
                                    }}
                                </StatusTag>
                                <template v-else>
                                    {{
                                        participante.ultima_reuniao
                                            ? formatarData(
                                                  participante.ultima_reuniao,
                                              )
                                            : 'Nenhuma'
                                    }}
                                </template>
                            </td>
                            <td class="max-w-64 truncate">
                                {{ participante.observacoes }}
                            </td>
                            <td class="text-right">
                                <button
                                    v-if="
                                        pode('pequenos-grupos.editar') &&
                                        participante.ve_observacao
                                    "
                                    type="button"
                                    class="text-[13px] font-medium text-primary"
                                    @click="abrir(participante)"
                                >
                                    Observação
                                </button>
                            </td>
                        </tr>
                        <tr v-if="participantes.data.length === 0">
                            <td
                                colspan="6"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Ninguém encontrado com esses filtros.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Paginacao
                :links="participantes.links"
                :de="participantes.from"
                :ate="participantes.to"
                :total="participantes.total"
            />
        </section>
    </div>

    <Modal
        :open="editando !== null"
        :title="`Observação de ${editando?.nome ?? ''}`"
        @close="editando = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoArea
                v-model="form.observacoes"
                label="Observação"
                :error="form.errors.observacoes"
            />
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
