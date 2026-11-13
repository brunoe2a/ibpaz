<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import PageHero from '@/components/PageHero.vue';
import LiderFormModal from '@/components/site/LiderFormModal.vue';
import type {
    LiderEditavel,
    MembroDoSite,
} from '@/components/site/LiderFormModal.vue';
import SeletorDeCongregacaoDoSite from '@/components/site/SeletorDeCongregacaoDoSite.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import site from '@/routes/site';

defineProps<{
    congregacao_id: number;
    congregacoes: { id: number; nome: string; tipo: string }[];
    lideres: LiderEditavel[];
    membros: MembroDoSite[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Site', href: '/site/configuracao' },
            { title: 'Liderança', href: '/site/lideranca' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete } = useSwal();

const modal = ref(false);
const editando = ref<LiderEditavel | null>(null);

function abrir(lider: LiderEditavel | null): void {
    editando.value = lider;
    modal.value = true;
}

function excluir(lider: LiderEditavel): void {
    void confirmDelete(
        `${lider.nome} sai da página de liderança do site e a foto é apagada.`,
        site.lideranca.destroy.url(lider.id),
        { preserveState: true },
    );
}
</script>

<template>
    <Head title="Liderança do site" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Lide"
            title-accent="rança"
            description="Os líderes que aparecem na página da igreja no site."
        >
            <template #actions>
                <button
                    v-if="pode('site.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Novo líder
                </button>
            </template>
        </PageHero>

        <SeletorDeCongregacaoDoSite
            :congregacao-id="congregacao_id"
            :congregacoes="congregacoes"
            :url-de="
                (id) => site.lideranca.index.url({ query: { congregacao: id } })
            "
        />

        <section class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Líder</th>
                        <th>Cargo</th>
                        <th>Instagram</th>
                        <th>Ordem</th>
                        <th>Situação</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="lider in lideres" :key="lider.id">
                        <td>
                            <div class="flex items-center gap-3">
                                <AvatarPessoa
                                    :nome="lider.nome"
                                    :url="lider.foto_url"
                                />
                                <span class="font-medium">{{
                                    lider.nome
                                }}</span>
                            </div>
                        </td>
                        <td>{{ lider.cargo }}</td>
                        <td>
                            {{ lider.instagram ? `@${lider.instagram}` : '' }}
                        </td>
                        <td>{{ lider.ordem }}</td>
                        <td>
                            <StatusTag
                                :tone="lider.ativo ? 'success' : 'neutral'"
                            >
                                {{ lider.ativo ? 'No ar' : 'Escondido' }}
                            </StatusTag>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <button
                                v-if="pode('site.editar')"
                                type="button"
                                class="mr-3 text-muted-foreground hover:text-primary"
                                aria-label="Editar líder"
                                @click="abrir(lider)"
                            >
                                <Pencil class="size-4" />
                            </button>
                            <button
                                v-if="pode('site.deletar')"
                                type="button"
                                class="text-muted-foreground hover:text-destructive"
                                aria-label="Excluir líder"
                                @click="excluir(lider)"
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="lideres.length === 0">
                        <td
                            colspan="6"
                            class="py-12 text-center text-[13px] text-muted-foreground"
                        >
                            Nenhum líder cadastrado.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <LiderFormModal
        :open="modal"
        :lider="editando"
        :congregacao-id="congregacao_id"
        :membros="membros"
        @close="modal = false"
    />
</template>
