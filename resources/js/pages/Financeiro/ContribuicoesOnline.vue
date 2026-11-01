<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import InputError from '@/components/InputError.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarMoeda } from '@/lib/mascaras';
import * as onlineRoutes from '@/routes/financeiro/contribuicoes-online';

type Pagamento = {
    id: number;
    data: string | null;
    pessoa: string;
    tipo: string | null;
    metodo: string;
    valor: string;
    status: string;
    status_rotulo: string;
    conferir: boolean;
    pode_lancar: boolean;
};

const props = defineProps<{
    pagamentos: {
        data: Pagamento[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { status: string };
    configuracao: {
        valor_minimo: string;
        valor_maximo: string;
        texto: string | null;
        cartao_publico: boolean;
        recusas_por_hora: number;
    };
    link: string;
    qr: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            {
                title: 'Contribuição online',
                href: '/financeiro/contribuicoes-online',
            },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError, toastSuccess } = useSwal();

const tom: Record<string, string> = {
    aguardando: 'warning',
    aprovado: 'success',
    recusado: 'danger',
    cancelado: 'neutral',
    estornado: 'neutral',
};

const form = useForm({ ...props.configuracao });

function salvar(): void {
    form.post(onlineRoutes.configurar.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
    });
}

function filtrar(status: string | null): void {
    router.get(onlineRoutes.index.url(), status ? { status } : {}, {
        preserveScroll: true,
    });
}

function resolver(pagamento: Pagamento, acao: string): void {
    router.post(
        onlineRoutes.resolver.url(pagamento.id),
        { acao },
        { preserveScroll: true },
    );
}

async function copiar(): Promise<void> {
    await navigator.clipboard.writeText(props.link);
    toastSuccess('Link copiado.');
}

const quando = (valor: string | null) =>
    valor ? new Date(valor).toLocaleString('pt-BR') : '';

const opcoes = computed(() => [
    { value: 'conferir', label: 'Para conferir' },
    { value: 'aguardando', label: 'Aguardando' },
    { value: 'aprovado', label: 'Aprovados' },
    { value: 'recusado', label: 'Recusados' },
    { value: 'estornado', label: 'Estornados' },
]);
</script>

<template>
    <Head title="Contribuição online" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Contribuição "
            title-accent="online"
            description="Pix e cartão pelo portal e pelo link público."
        />

        <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
            <section class="adm-card flex flex-col items-center gap-3 p-5">
                <img
                    :src="qr"
                    alt="QR Code do link de contribuição"
                    class="size-48"
                />
                <button
                    type="button"
                    class="text-sm font-medium text-primary"
                    @click="copiar"
                >
                    Copiar link
                </button>
                <div class="flex gap-3 text-sm">
                    <a :href="onlineRoutes.qr.url()" class="font-medium">
                        QR em PNG
                    </a>
                    <a
                        :href="onlineRoutes.cartaz.url()"
                        target="_blank"
                        class="font-medium"
                    >
                        Cartaz em PDF
                    </a>
                </div>
            </section>

            <form
                v-if="pode('contribuicoes.editar')"
                class="adm-card grid gap-4 p-5 sm:grid-cols-2"
                @submit.prevent="salvar"
            >
                <div>
                    <label class="field-label">Valor mínimo</label>
                    <MoneyInput v-model="form.valor_minimo" />
                    <InputError :message="form.errors.valor_minimo" />
                </div>
                <div>
                    <label class="field-label">Valor máximo</label>
                    <MoneyInput v-model="form.valor_maximo" />
                    <InputError :message="form.errors.valor_maximo" />
                </div>
                <div class="sm:col-span-2">
                    <CampoArea v-model="form.texto" label="Texto da tela" />
                </div>
                <div>
                    <label class="field-label"
                        >Alerta de recusas por hora</label
                    >
                    <input
                        v-model.number="form.recusas_por_hora"
                        type="number"
                        min="1"
                        class="field-input"
                    />
                </div>
                <CheckboxField
                    v-model="form.cartao_publico"
                    label="Cartão no link público"
                    description="Desligue na hora se notar teste de cartão. O Pix continua."
                />
                <button
                    type="submit"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                    :disabled="form.processing"
                >
                    Salvar
                </button>
            </form>
        </div>

        <div class="max-w-xs">
            <SimpleSelect
                :model-value="filtros.status"
                :options="opcoes"
                allow-empty
                empty-label="Todos"
                placeholder="Todos"
                @update:model-value="filtrar"
            />
        </div>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Quando</th>
                            <th>Pessoa</th>
                            <th>Tipo</th>
                            <th class="text-right">Valor</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="pagamento in pagamentos.data"
                            :key="pagamento.id"
                        >
                            <td>{{ quando(pagamento.data) }}</td>
                            <td>{{ pagamento.pessoa }}</td>
                            <td>
                                {{ pagamento.tipo }} · {{ pagamento.metodo }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(pagamento.valor) }}
                            </td>
                            <td>
                                <StatusTag :tone="tom[pagamento.status]">
                                    {{ pagamento.status_rotulo }}
                                </StatusTag>
                                <StatusTag
                                    v-if="pagamento.conferir"
                                    tone="danger"
                                    class="ml-1"
                                >
                                    Conferir
                                </StatusTag>
                            </td>
                            <td class="text-right text-[13px] font-medium">
                                <template
                                    v-if="
                                        pagamento.conferir &&
                                        pode('contribuicoes.editar')
                                    "
                                >
                                    <button
                                        v-if="pagamento.pode_lancar"
                                        type="button"
                                        class="mr-3 text-primary"
                                        @click="resolver(pagamento, 'lancar')"
                                    >
                                        Lançar
                                    </button>
                                    <button
                                        type="button"
                                        @click="
                                            resolver(pagamento, 'dispensar')
                                        "
                                    >
                                        Dispensar
                                    </button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="pagamentos.data.length === 0">
                            <td
                                colspan="6"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum pagamento por aqui.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Paginacao
                :links="pagamentos.links"
                :de="pagamentos.from"
                :ate="pagamentos.to"
                :total="pagamentos.total"
            />
        </section>
    </div>
</template>
