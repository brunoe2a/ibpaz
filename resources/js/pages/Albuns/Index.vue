<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    CalendarDays,
    Copy,
    Images,
    Plus,
    ScanFace,
    Search,
} from 'lucide-vue-next';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as albunsRoutes from '@/routes/albuns';
import * as reconhecimentoRoutes from '@/routes/reconhecimento-facial';

const props = defineProps<{
    albuns: {
        data: {
            id: number;
            titulo: string;
            data: string | null;
            publico: boolean;
            capa_url: string | null;
            total_fotos: number;
            congregacao_nome: string | null;
            evento_nome: string | null;
        }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { busca: string };
    congregacoes: OpcaoCongregacao[];
    url_galeria_publica: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Galeria', href: '/albuns' }] },
});

const { pode, congregacaoId } = usePermissoes();
const { toastError, toastSuccess } = useSwal();

const { filtros, carregando } = useFiltrosListagem(
    albunsRoutes.index.url(),
    { ...props.filtros },
    { only: ['albuns', 'filtros'] },
);

const modalNovo = ref(false);

const form = useForm({
    congregacao_id: congregacaoId.value,
    titulo: '',
    descricao: '',
    data_album: '',
    publico: false,
});

function abrirNovo(): void {
    form.reset();
    form.clearErrors();
    modalNovo.value = true;
}

function salvar(): void {
    form.post(albunsRoutes.store.url(), {
        onSuccess: () => {
            modalNovo.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

async function copiarLink(): Promise<void> {
    await navigator.clipboard.writeText(props.url_galeria_publica);
    toastSuccess('Link da galeria copiado.');
}
</script>

<template>
    <Head title="Galeria de fotos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Galeria de "
            title-accent="fotos"
            description="Álbuns da igreja, separados por culto e evento. Só os publicados aparecem no link público."
            eyebrow="Galeria"
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="copiarLink"
                >
                    <Copy class="size-4" />
                    Copiar link público
                </button>
                <Link
                    v-if="pode('galeria.editar')"
                    :href="reconhecimentoRoutes.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ScanFace class="size-4" />
                    Reconhecimento facial
                </Link>
                <button
                    v-if="pode('galeria.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirNovo"
                >
                    <Plus class="size-4" />
                    Novo álbum
                </button>
            </template>
        </PageHero>

        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                v-model="filtros.busca"
                type="search"
                placeholder="Buscar álbum..."
                class="field-input pl-9"
            />
        </div>

        <p
            v-if="albuns.data.length === 0"
            class="adm-card p-8 text-center text-sm text-muted-foreground"
        >
            {{ carregando ? 'Carregando...' : 'Nenhum álbum por aqui ainda.' }}
        </p>

        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link
                v-for="album in albuns.data"
                :key="album.id"
                :href="albunsRoutes.show.url(album.id)"
                class="adm-card flex flex-col overflow-hidden transition-colors hover:border-primary"
            >
                <div class="grid aspect-video place-items-center bg-muted">
                    <img
                        v-if="album.capa_url"
                        :src="album.capa_url"
                        alt=""
                        loading="lazy"
                        class="size-full object-cover"
                    />
                    <Images v-else class="size-8 text-muted-foreground" />
                </div>
                <div class="flex flex-col gap-1.5 p-4">
                    <div class="flex items-start justify-between gap-2">
                        <span class="adm-title text-base">{{
                            album.titulo
                        }}</span>
                        <StatusTag
                            :tone="album.publico ? 'success' : 'neutral'"
                        >
                            {{ album.publico ? 'Publicado' : 'Privado' }}
                        </StatusTag>
                    </div>
                    <span
                        class="inline-flex items-center gap-1.5 text-[12.5px] text-muted-foreground"
                    >
                        <CalendarDays class="size-3.5" />
                        {{ formatarData(album.data) || 'Sem data' }} ·
                        {{ album.total_fotos }} foto(s)
                    </span>
                    <span
                        v-if="album.evento_nome"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Evento: {{ album.evento_nome }}
                    </span>
                </div>
            </Link>
        </div>

        <Paginacao
            :links="albuns.links"
            :de="albuns.from"
            :ate="albuns.to"
            :total="albuns.total"
        />
    </div>

    <Modal
        :open="modalNovo"
        eyebrow="Galeria"
        title="Novo álbum"
        max-width="lg"
        @close="modalNovo = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div>
                <label class="field-label">Congregação</label>
                <div class="mt-1">
                    <CongregacaoSelect
                        v-model="form.congregacao_id"
                        :congregacoes="congregacoes"
                    />
                </div>
                <InputError :message="form.errors.congregacao_id" />
            </div>
            <CampoTexto
                v-model="form.titulo"
                label="Título"
                placeholder="Culto de Natal"
                :error="form.errors.titulo"
            />
            <CampoData
                v-model="form.data_album"
                label="Data"
                :error="form.errors.data_album"
            />
            <CampoArea
                v-model="form.descricao"
                label="Descrição (opcional)"
                :error="form.errors.descricao"
            />
            <CheckboxField
                v-model="form.publico"
                label="Publicar no link público"
                description="Qualquer pessoa com o link verá as fotos. Publique só o que a igreja pode divulgar."
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalNovo = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="form.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                @click="salvar"
            >
                {{ form.processing ? 'Salvando...' : 'Criar álbum' }}
            </button>
        </template>
    </Modal>
</template>
