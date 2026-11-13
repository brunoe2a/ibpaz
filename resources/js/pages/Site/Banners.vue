<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ImageOff, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import PageHero from '@/components/PageHero.vue';
import BannerFormModal from '@/components/site/BannerFormModal.vue';
import type { BannerEditavel } from '@/components/site/BannerFormModal.vue';
import SeletorDeCongregacaoDoSite from '@/components/site/SeletorDeCongregacaoDoSite.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import site from '@/routes/site';

defineProps<{
    congregacao_id: number;
    congregacoes: { id: number; nome: string; tipo: string }[];
    banners: BannerEditavel[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Site', href: '/site/configuracao' },
            { title: 'Banners', href: '/site/banners' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete } = useSwal();

const modal = ref(false);
const editando = ref<BannerEditavel | null>(null);

function abrir(banner: BannerEditavel | null): void {
    editando.value = banner;
    modal.value = true;
}

function excluir(banner: BannerEditavel): void {
    void confirmDelete(
        `O banner "${banner.titulo}" sai do site e a imagem é apagada.`,
        site.banners.destroy.url(banner.id),
        { preserveState: true },
    );
}

function periodo(banner: BannerEditavel): string {
    if (!banner.inicio_em && !banner.fim_em) {
        return 'Sempre';
    }

    const de = banner.inicio_em ? formatarData(banner.inicio_em) : 'já';
    const ate = banner.fim_em ? formatarData(banner.fim_em) : 'sem fim';

    return `${de} a ${ate}`;
}
</script>

<template>
    <Head title="Banners do site" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Ban"
            title-accent="ners"
            description="As imagens de destaque que aparecem no início do site."
        >
            <template #actions>
                <button
                    v-if="pode('site.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir(null)"
                >
                    <Plus class="size-4" />
                    Novo banner
                </button>
            </template>
        </PageHero>

        <SeletorDeCongregacaoDoSite
            :congregacao-id="congregacao_id"
            :congregacoes="congregacoes"
            :url-de="
                (id) => site.banners.index.url({ query: { congregacao: id } })
            "
        />

        <section class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Imagem</th>
                        <th>Título</th>
                        <th>Período</th>
                        <th>Ordem</th>
                        <th>Situação</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="banner in banners" :key="banner.id">
                        <td>
                            <img
                                v-if="banner.imagem_url"
                                :src="banner.imagem_url"
                                :alt="banner.titulo"
                                class="h-12 w-20 rounded-lg border border-border object-cover"
                            />
                            <span
                                v-else
                                class="grid h-12 w-20 place-items-center rounded-lg bg-muted text-muted-foreground"
                            >
                                <ImageOff class="size-4" />
                            </span>
                        </td>
                        <td>
                            <div class="font-medium">{{ banner.titulo }}</div>
                            <div
                                v-if="banner.rotulo"
                                class="text-[12px] text-muted-foreground"
                            >
                                {{ banner.rotulo }}
                            </div>
                        </td>
                        <td class="text-[13px] whitespace-nowrap">
                            {{ periodo(banner) }}
                        </td>
                        <td>{{ banner.ordem }}</td>
                        <td>
                            <StatusTag
                                :tone="banner.ativo ? 'success' : 'neutral'"
                            >
                                {{ banner.ativo ? 'No ar' : 'Escondido' }}
                            </StatusTag>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <button
                                v-if="pode('site.editar')"
                                type="button"
                                class="mr-3 text-muted-foreground hover:text-primary"
                                aria-label="Editar banner"
                                @click="abrir(banner)"
                            >
                                <Pencil class="size-4" />
                            </button>
                            <button
                                v-if="pode('site.deletar')"
                                type="button"
                                class="text-muted-foreground hover:text-destructive"
                                aria-label="Excluir banner"
                                @click="excluir(banner)"
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="banners.length === 0">
                        <td
                            colspan="6"
                            class="py-12 text-center text-[13px] text-muted-foreground"
                        >
                            Nenhum banner cadastrado.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <BannerFormModal
        :open="modal"
        :banner="editando"
        :congregacao-id="congregacao_id"
        @close="modal = false"
    />
</template>
