<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    Copy,
    ImageUp,
    LoaderCircle,
    Pencil,
    ScanFace,
    Trash2,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import EnvioDeFotos from '@/components/galeria/EnvioDeFotos.vue';
import GradeDeFotos from '@/components/galeria/GradeDeFotos.vue';
import VisualizadorDeFotos from '@/components/galeria/VisualizadorDeFotos.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import type { ResumoDaFila } from '@/lib/galeria/fila-de-fotos';
import { postar } from '@/lib/galeria/requisicoes';
import { encontrarRostos } from '@/lib/galeria/rostos';
import { formatarData } from '@/lib/mascaras';
import * as albunsRoutes from '@/routes/albuns';
import * as fotosRoutes from '@/routes/albuns/fotos';
import * as vinculosRoutes from '@/routes/albuns/fotos/vinculos';
import * as sugestoesRoutes from '@/routes/albuns/sugestoes';
import * as eventosRoutes from '@/routes/eventos';

type Vinculo = {
    id: number;
    membro_id: number;
    nome: string | null;
    status: string;
    status_rotulo: string;
    status_tom: string;
    origem: string;
    caixa: { x: number; y: number; largura: number; altura: number } | null;
};

type Foto = {
    id: number;
    miniatura_url: string;
    grande_url: string;
    analisada: boolean;
    vinculos: Vinculo[];
};

const props = defineProps<{
    album: {
        id: number;
        congregacao_id: number;
        titulo: string;
        descricao: string | null;
        data: string | null;
        publico: boolean;
        url_publica: string | null;
        capa_foto_id: number | null;
        total_fotos: number;
        evento: { id: number; nome: string } | null;
    };
    fotos: {
        data: Foto[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    fotos_sem_analise: { id: number; url: string }[];
    sugestoes_pendentes: number;
    membros_com_rosto: number;
    membros: { value: string; label: string }[];
    congregacoes: OpcaoCongregacao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Galeria', href: '/albuns' },
            { title: 'Álbum', href: '/albuns' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, toastError, toastInfo, toastSuccess } = useSwal();

// ------------------------------------------------------------------ Visualizador
const fotoAberta = ref<number | null>(null);
const membroParaMarcar = ref('');

const fotoAtual = computed(() =>
    fotoAberta.value === null
        ? null
        : (props.fotos.data[fotoAberta.value] ?? null),
);

function preservar() {
    return { preserveScroll: true, preserveState: true };
}

function revisar(vinculo: Vinculo, status: 'confirmado' | 'recusado'): void {
    if (!fotoAtual.value) {
        return;
    }

    router.patch(
        vinculosRoutes.update.url({
            album: props.album.id,
            foto: fotoAtual.value.id,
            vinculo: vinculo.id,
        }),
        { status },
        preservar(),
    );
}

function marcar(): void {
    if (!fotoAtual.value || membroParaMarcar.value === '') {
        return;
    }

    router.post(
        vinculosRoutes.store.url({
            album: props.album.id,
            foto: fotoAtual.value.id,
        }),
        { membro_id: membroParaMarcar.value },
        {
            ...preservar(),
            onSuccess: () => {
                membroParaMarcar.value = '';
            },
        },
    );
}

function definirCapa(): void {
    if (fotoAtual.value) {
        router.post(
            fotosRoutes.capa.url({
                album: props.album.id,
                foto: fotoAtual.value.id,
            }),
            {},
            preservar(),
        );
    }
}

function removerFoto(): void {
    if (!fotoAtual.value) {
        return;
    }

    void confirmDelete(
        'A foto sai do álbum e do link público, e as marcações vão junto.',
        fotosRoutes.destroy.url({
            album: props.album.id,
            foto: fotoAtual.value.id,
        }),
        {
            preserveState: true,
            onSuccess: () => {
                fotoAberta.value = null;
            },
        },
    );
}

// ------------------------------------------------------------- Envio e análise
function aoConcluirEnvio(resumo: ResumoDaFila): void {
    router.reload();

    if (resumo.enviadas > 0) {
        toastSuccess(
            `${resumo.enviadas} foto(s) enviada(s), ${resumo.sugestoes} sugestão(ões) de pessoas.`,
        );
    }
}

const analisando = ref(false);
const analisadas = ref(0);

async function procurarRostos(): Promise<void> {
    analisando.value = true;
    analisadas.value = 0;
    let sugestoes = 0;

    try {
        for (const foto of props.fotos_sem_analise) {
            const imagem = await (await fetch(foto.url)).blob();
            const rostos = await encontrarRostos(imagem);
            const resposta = await postar(
                fotosRoutes.rostos.url({
                    album: props.album.id,
                    foto: foto.id,
                }),
                { rostos },
            );

            if (!resposta.ok) {
                throw new Error('análise recusada');
            }

            sugestoes += ((await resposta.json()) as { sugestoes: number })
                .sugestoes;
            analisadas.value++;
        }

        toastInfo(`Análise concluída: ${sugestoes} sugestão(ões) de pessoas.`);
    } catch {
        toastError('A análise parou no meio. O que já foi feito está salvo.');
    } finally {
        analisando.value = false;
        router.reload();
    }
}

function confirmarSugestoes(): void {
    router.post(sugestoesRoutes.confirmar.url(props.album.id), {}, preservar());
}

// ------------------------------------------------------------------ Álbum
const modalEdicao = ref(false);

const form = useForm({
    congregacao_id: props.album.congregacao_id as number | null,
    titulo: props.album.titulo,
    descricao: props.album.descricao ?? '',
    data_album: props.album.data ?? '',
    publico: props.album.publico,
});

function salvar(): void {
    form.put(albunsRoutes.update.url(props.album.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalEdicao.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

function excluir(): void {
    void confirmDelete(
        `O álbum "${props.album.titulo}" e todas as fotos serão apagados.`,
        albunsRoutes.destroy.url(props.album.id),
    );
}

async function copiarLink(): Promise<void> {
    if (props.album.url_publica) {
        await navigator.clipboard.writeText(props.album.url_publica);
        toastSuccess('Link do álbum copiado.');
    }
}
</script>

<template>
    <Head :title="album.titulo" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="album.titulo"
            :description="album.descricao ?? `${album.total_fotos} foto(s)`"
            :eyebrow="formatarData(album.data) || 'Galeria'"
        >
            <template #actions>
                <Link
                    :href="albunsRoutes.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
                <button
                    v-if="album.url_publica"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="copiarLink"
                >
                    <Copy class="size-4" />
                    Copiar link
                </button>
                <button
                    v-if="pode('galeria.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="modalEdicao = true"
                >
                    <Pencil class="size-4" />
                    Editar álbum
                </button>
            </template>
        </PageHero>

        <div
            class="flex flex-wrap items-center gap-2 text-[12.5px] text-muted-foreground"
        >
            <StatusTag :tone="album.publico ? 'success' : 'neutral'">
                {{ album.publico ? 'Publicado' : 'Privado' }}
            </StatusTag>
            <Link
                v-if="album.evento"
                :href="eventosRoutes.show.url(album.evento.id)"
                class="text-primary hover:underline"
            >
                Evento: {{ album.evento.nome }}
            </Link>
        </div>

        <EnvioDeFotos
            v-if="pode('galeria.cadastrar')"
            :album-id="album.id"
            :reconhecer="membros_com_rosto > 0"
            @concluido="aoConcluirEnvio"
        />

        <section
            v-if="
                pode('galeria.editar') &&
                (sugestoes_pendentes > 0 ||
                    (fotos_sem_analise.length > 0 && membros_com_rosto > 0))
            "
            class="adm-card flex flex-wrap items-center justify-between gap-3 p-4"
        >
            <div class="flex items-center gap-2 text-sm">
                <ScanFace class="size-4 text-muted-foreground" />
                <span v-if="analisando">
                    Analisando {{ analisadas }} de
                    {{ fotos_sem_analise.length }} fotos...
                </span>
                <span v-else-if="sugestoes_pendentes > 0">
                    {{ sugestoes_pendentes }} pessoa(s) sugerida(s) para
                    revisar. Só as confirmadas aparecem no portal do membro.
                </span>
                <span v-else>
                    {{ fotos_sem_analise.length }} foto(s) ainda sem análise.
                </span>
            </div>
            <div class="flex gap-2">
                <button
                    v-if="fotos_sem_analise.length > 0 && membros_com_rosto > 0"
                    type="button"
                    :disabled="analisando"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground disabled:opacity-60"
                    @click="procurarRostos"
                >
                    <LoaderCircle
                        v-if="analisando"
                        class="size-3.5 animate-spin"
                    />
                    Procurar rostos
                </button>
                <button
                    v-if="sugestoes_pendentes > 0"
                    type="button"
                    class="rounded-[10px] bg-primary px-3 py-2 text-[12.5px] font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="confirmarSugestoes"
                >
                    Confirmar todas
                </button>
            </div>
        </section>

        <p
            v-if="fotos.data.length === 0"
            class="adm-card flex flex-col items-center gap-2 p-8 text-center text-sm text-muted-foreground"
        >
            <ImageUp class="size-6" />
            Este álbum ainda não tem fotos.
        </p>

        <GradeDeFotos v-else :fotos="fotos.data" @abrir="fotoAberta = $event">
            <template #selo="{ foto }">
                <span
                    v-if="
                        (foto as Foto).vinculos.some(
                            (v) => v.status === 'sugerido',
                        )
                    "
                    class="absolute top-2 right-2 rounded-full bg-warning-soft px-2 py-0.5 text-[10.5px] font-semibold text-warning"
                >
                    Revisar
                </span>
            </template>
        </GradeDeFotos>

        <Paginacao
            :links="fotos.links"
            :de="fotos.from"
            :ate="fotos.to"
            :total="fotos.total"
        />

        <button
            v-if="pode('galeria.deletar')"
            type="button"
            class="inline-flex items-center gap-1.5 self-start text-[12.5px] font-medium text-destructive"
            @click="excluir"
        >
            <Trash2 class="size-3.5" />
            Apagar álbum
        </button>
    </div>

    <VisualizadorDeFotos v-model:indice="fotoAberta" :fotos="fotos.data">
        <template #sobre-imagem>
            <template
                v-for="vinculo in fotoAtual?.vinculos ?? []"
                :key="vinculo.id"
            >
                <span
                    v-if="vinculo.caixa"
                    class="pointer-events-none absolute rounded border-2"
                    :class="
                        vinculo.status === 'confirmado'
                            ? 'border-success'
                            : 'border-warning'
                    "
                    :style="{
                        left: `${vinculo.caixa.x * 100}%`,
                        top: `${vinculo.caixa.y * 100}%`,
                        width: `${vinculo.caixa.largura * 100}%`,
                        height: `${vinculo.caixa.altura * 100}%`,
                    }"
                />
            </template>
        </template>

        <template #lateral>
            <div class="flex flex-col gap-4">
                <h3 class="adm-title text-base">Pessoas na foto</h3>

                <p
                    v-if="(fotoAtual?.vinculos.length ?? 0) === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Ninguém marcado nesta foto.
                </p>

                <ul class="flex flex-col gap-2">
                    <li
                        v-for="vinculo in fotoAtual?.vinculos ?? []"
                        :key="vinculo.id"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span class="flex min-w-0 flex-col gap-1">
                            <span class="truncate">{{ vinculo.nome }}</span>
                            <StatusTag
                                :tone="vinculo.status_tom"
                                class="self-start"
                            >
                                {{ vinculo.status_rotulo }}
                            </StatusTag>
                        </span>
                        <span
                            v-if="pode('galeria.editar')"
                            class="flex shrink-0 gap-1"
                        >
                            <button
                                v-if="vinculo.status === 'sugerido'"
                                type="button"
                                aria-label="Confirmar"
                                class="grid size-8 place-items-center rounded-lg text-success transition-colors hover:bg-success-soft"
                                @click="revisar(vinculo, 'confirmado')"
                            >
                                <Check class="size-4" />
                            </button>
                            <button
                                type="button"
                                aria-label="Não é esta pessoa"
                                class="grid size-8 place-items-center rounded-lg text-destructive transition-colors hover:bg-danger-soft"
                                @click="revisar(vinculo, 'recusado')"
                            >
                                <X class="size-4" />
                            </button>
                        </span>
                    </li>
                </ul>

                <div v-if="pode('galeria.editar')" class="flex flex-col gap-2">
                    <label class="field-label">Marcar membro</label>
                    <SearchableSelect
                        v-model="membroParaMarcar"
                        :options="membros"
                        placeholder="Selecione o membro"
                    />
                    <button
                        type="button"
                        :disabled="membroParaMarcar === ''"
                        class="rounded-[10px] border border-border px-3 py-2 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground disabled:opacity-60"
                        @click="marcar"
                    >
                        Marcar na foto
                    </button>
                </div>

                <div
                    class="flex flex-wrap gap-3 border-t border-[color:var(--border-soft)] pt-3"
                >
                    <button
                        v-if="
                            pode('galeria.editar') &&
                            fotoAtual?.id !== album.capa_foto_id
                        "
                        type="button"
                        class="text-[12.5px] font-medium text-primary"
                        @click="definirCapa"
                    >
                        Usar como capa
                    </button>
                    <button
                        v-if="pode('galeria.deletar')"
                        type="button"
                        class="text-[12.5px] font-medium text-destructive"
                        @click="removerFoto"
                    >
                        Remover foto
                    </button>
                </div>
            </div>
        </template>
    </VisualizadorDeFotos>

    <Modal
        :open="modalEdicao"
        eyebrow="Galeria"
        title="Editar álbum"
        max-width="lg"
        @close="modalEdicao = false"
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
                @click="modalEdicao = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="form.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                @click="salvar"
            >
                {{ form.processing ? 'Salvando...' : 'Salvar' }}
            </button>
        </template>
    </Modal>
</template>
