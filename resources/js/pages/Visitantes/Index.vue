<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    FileText,
    HeartHandshake,
    Phone,
    Plus,
    QrCode,
    Search,
    Sparkles,
    UserCheck,
} from 'lucide-vue-next';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarTelefone } from '@/lib/mascaras';
import * as visitantesRoutes from '@/routes/visitantes';

type Visitante = {
    id: number;
    nome: string;
    celular: string | null;
    congregacao_nome: string | null;
    categoria_rotulo: string;
    categoria_tom: string;
    situacao_rotulo: string;
    situacao_tom: string;
    visitas_count: number;
    ultima_visita_em: string | null;
};

const props = defineProps<{
    visitantes: {
        data: Visitante[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { busca: string; congregacao_id: string; aba: string };
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
    estatisticas: {
        novos_no_mes: number;
        em_acompanhamento: number;
        congregados: number;
        viraram_membro_no_ano: number;
    };
    link_publico: string;
    qr_publico: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Visitantes e congregados', href: '/visitantes' },
        ],
    },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { toastError, toastSuccess } = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    visitantesRoutes.index.url(),
    { ...props.filtros },
    { only: ['visitantes', 'filtros', 'estatisticas'] },
);

const abas = [
    { valor: 'todos', rotulo: 'Todos' },
    { valor: 'contato', rotulo: 'Precisa de contato' },
    { valor: 'congregados', rotulo: 'Congregados' },
];

function definirCongregacao(valor: number | null): void {
    filtros.congregacao_id = valor === null ? '' : String(valor);
}

const modalNovo = ref(false);
const modalLink = ref(false);

const form = useForm({
    congregacao_id: props.congregacao_padrao,
    nome: '',
    celular: null as string | null,
    aceita_contato: true,
});

function salvar(): void {
    form.post(visitantesRoutes.store.url(), {
        onError: () => toastError('Confira os dados destacados.'),
    });
}

async function copiarLink(): Promise<void> {
    await navigator.clipboard.writeText(props.link_publico);
    toastSuccess('Link copiado.');
}
</script>

<template>
    <Head title="Visitantes e congregados" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Visitantes e "
            title-accent="congregados"
            description="Quem chegou à igreja, quem precisa de contato e quem já está caminhando com a gente."
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium transition-colors hover:bg-secondary"
                    @click="modalLink = true"
                >
                    <QrCode class="size-4" />
                    Link e QR Code
                </button>
                <button
                    v-if="pode('visitantes.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground transition-opacity hover:opacity-90"
                    @click="modalNovo = true"
                >
                    <Plus class="size-4" />
                    Novo visitante
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Novos no mês"
                :value="String(estatisticas.novos_no_mes)"
                :icon="Sparkles"
                tone="info"
            />
            <StatCard
                label="Em acompanhamento"
                :value="String(estatisticas.em_acompanhamento)"
                :icon="Phone"
                tone="warning"
            />
            <StatCard
                label="Congregados"
                :value="String(estatisticas.congregados)"
                :icon="HeartHandshake"
                tone="primary"
            />
            <StatCard
                label="Viraram membro no ano"
                :value="String(estatisticas.viraram_membro_no_ano)"
                :icon="UserCheck"
                tone="success"
            />
        </div>

        <section
            class="adm-card flex flex-col gap-3 p-4 xl:flex-row xl:items-center"
        >
            <div class="flex flex-wrap gap-1">
                <button
                    v-for="aba in abas"
                    :key="aba.valor"
                    type="button"
                    class="rounded-[10px] px-3 py-2 text-sm font-medium transition-colors"
                    :class="
                        filtros.aba === aba.valor
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-secondary'
                    "
                    @click="filtros.aba = aba.valor"
                >
                    {{ aba.rotulo }}
                </button>
            </div>

            <div class="relative flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="filtros.busca"
                    type="search"
                    placeholder="Buscar por nome ou celular..."
                    class="field-input pl-9"
                />
            </div>

            <div v-if="veTodasCongregacoes" class="xl:w-48">
                <CongregacaoSelect
                    :model-value="
                        filtros.congregacao_id === ''
                            ? null
                            : Number(filtros.congregacao_id)
                    "
                    :congregacoes="congregacoes"
                    permitir-todas
                    :somente-ativas="false"
                    @update:model-value="definirCongregacao"
                />
            </div>

            <button
                type="button"
                class="text-sm text-muted-foreground hover:text-foreground"
                @click="limpar"
            >
                Limpar
            </button>
        </section>

        <section
            class="adm-card overflow-hidden"
            :class="{ 'opacity-60': carregando }"
        >
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Celular</th>
                            <th>Categoria</th>
                            <th>Situação</th>
                            <th>Visitas</th>
                            <th>Última visita</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="visitante in visitantes.data"
                            :key="visitante.id"
                        >
                            <td>
                                <Link
                                    :href="
                                        visitantesRoutes.show.url(visitante.id)
                                    "
                                    class="font-medium hover:text-primary"
                                >
                                    {{ visitante.nome }}
                                </Link>
                                <p
                                    v-if="veTodasCongregacoes"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ visitante.congregacao_nome }}
                                </p>
                            </td>
                            <td>
                                {{ formatarTelefone(visitante.celular) || '—' }}
                            </td>
                            <td>
                                <StatusTag :tone="visitante.categoria_tom">
                                    {{ visitante.categoria_rotulo }}
                                </StatusTag>
                            </td>
                            <td>
                                <StatusTag :tone="visitante.situacao_tom">
                                    {{ visitante.situacao_rotulo }}
                                </StatusTag>
                            </td>
                            <td>{{ visitante.visitas_count }}</td>
                            <td>
                                {{
                                    formatarData(visitante.ultima_visita_em) ||
                                    '—'
                                }}
                            </td>
                        </tr>
                        <tr v-if="visitantes.data.length === 0">
                            <td
                                colspan="6"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Ninguém por aqui com estes filtros.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="border-t border-border p-4">
                <Paginacao
                    :links="visitantes.links"
                    :de="visitantes.from"
                    :ate="visitantes.to"
                    :total="visitantes.total"
                />
            </div>
        </section>
    </div>

    <Modal
        :open="modalNovo"
        title="Novo visitante"
        eyebrow="Recepção"
        @close="modalNovo = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div v-if="veTodasCongregacoes">
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                />
                <InputError :message="form.errors.congregacao_id" />
            </div>

            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoTexto
                v-model="form.celular"
                label="Celular"
                mascara="(##) #####-####"
                :error="form.errors.celular"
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

    <Modal
        :open="modalLink"
        title="Link para visitantes"
        eyebrow="Recepção e telão"
        @close="modalLink = false"
    >
        <div class="flex flex-col items-center gap-4 text-center">
            <img
                :src="qr_publico"
                alt="QR Code do formulário de visitantes"
                class="size-52 rounded-lg bg-white p-2"
            />
            <p class="text-sm break-all text-muted-foreground">
                {{ link_publico }}
            </p>
            <div class="flex flex-wrap justify-center gap-2">
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                    @click="copiarLink"
                >
                    Copiar link
                </button>
                <a
                    :href="visitantesRoutes.cartaz.url()"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    <FileText class="size-4" />
                    Cartaz em PDF
                </a>
            </div>
        </div>
    </Modal>
</template>
