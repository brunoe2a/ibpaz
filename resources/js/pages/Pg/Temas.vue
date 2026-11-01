<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import PageHero from '@/components/PageHero.vue';
import TemaFormModal from '@/components/pg/TemaFormModal.vue';
import type { TemaEditavel } from '@/components/pg/TemaFormModal.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import pg from '@/routes/pg';

type Tema = TemaEditavel & { em_uso: boolean };

defineProps<{
    congregacao_id: number | null;
    temas: Tema[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Temas', href: '/pgs/temas' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError } = useSwal();

const modal = ref(false);
const editando = ref<Tema | null>(null);

function abrir(tema: Tema | null): void {
    editando.value = tema;
    modal.value = true;
}

function excluir(tema: Tema): void {
    void confirmDelete(
        `O tema ${tema.titulo} e os arquivos dele serão removidos.`,
        pg.temas.destroy.url(tema.id),
        {
            preserveState: true,
            onError: () =>
                toastError(
                    'Este tema já está em relatórios. Edite em vez de excluir.',
                ),
        },
    );
}
</script>

<template>
    <Head title="Temas dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Te"
            title-accent="mas"
            description="O material da semana, para os líderes baixarem."
        >
            <template #actions>
                <button
                    v-if="pode('pequenos-grupos.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Novo tema
                </button>
            </template>
        </PageHero>

        <section class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Tema</th>
                        <th>Materiais</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="tema in temas" :key="tema.id">
                        <td>{{ formatarData(tema.data) }}</td>
                        <td class="font-medium">{{ tema.titulo }}</td>
                        <td class="text-[13px] font-medium whitespace-nowrap">
                            <a
                                v-if="tema.material_url"
                                :href="tema.material_url"
                                class="mr-3 text-primary"
                            >
                                Semana
                            </a>
                            <a
                                v-if="tema.material_antes_url"
                                :href="tema.material_antes_url"
                                class="mr-3 text-primary"
                            >
                                PRÉ
                            </a>
                            <a
                                v-if="tema.material_depois_url"
                                :href="tema.material_depois_url"
                                class="text-primary"
                            >
                                PÓS
                            </a>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <button
                                v-if="pode('pequenos-grupos.editar')"
                                type="button"
                                class="mr-3 text-muted-foreground hover:text-primary"
                                aria-label="Editar tema"
                                @click="abrir(tema)"
                            >
                                <Pencil class="size-4" />
                            </button>
                            <button
                                v-if="
                                    pode('pequenos-grupos.deletar') &&
                                    !tema.em_uso
                                "
                                type="button"
                                class="text-muted-foreground hover:text-destructive"
                                aria-label="Excluir tema"
                                @click="excluir(tema)"
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="temas.length === 0">
                        <td
                            colspan="4"
                            class="py-12 text-center text-[13px] text-muted-foreground"
                        >
                            Nenhum tema publicado.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <TemaFormModal
        :open="modal"
        :tema="editando"
        :congregacao-id="congregacao_id"
        @close="modal = false"
    />
</template>
