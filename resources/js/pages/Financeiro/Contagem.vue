<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import * as contagensRoutes from '@/routes/financeiro/contagens';

type Item = {
    tipo_id: number;
    forma: string;
    valor: number;
    membro_id: number | null;
    membro_nome: string | null;
};

const props = defineProps<{
    contagem: {
        id: number;
        data: string;
        status: string;
        status_rotulo: string;
        conta_nome: string | null;
        contado_por_1: number | null;
        primeiro_nome: string | null;
        segundo_nome: string | null;
    };
    itens: Item[];
    tipos: { id: number; nome: string }[];
    formas: { value: string; label: string }[];
    membros: { value: string; label: string }[];
    pode_escrever: boolean;
    usuario_id: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Financeiro', href: '/financeiro' },
            { title: 'Contagem do culto', href: '/financeiro/contagens' },
            { title: 'Detalhes', href: '#' },
        ],
    },
});

const { toastError } = useSwal();

const editavel = computed(
    () => props.pode_escrever && props.contagem.status === 'aberta',
);

// Grade: cada celula e o valor sem nome daquele tipo e forma.
const grade = reactive<Record<string, number>>({});

for (const item of props.itens) {
    if (item.membro_id === null) {
        const chave = `${item.tipo_id}|${item.forma}`;
        grade[chave] = (grade[chave] ?? 0) + item.valor;
    }
}

const envelopes = ref(
    props.itens
        .filter((item) => item.membro_id !== null)
        .map((item) => ({ ...item })),
);

const novo = reactive({
    tipo_id: (props.tipos[0]?.id.toString() ?? null) as string | null,
    forma: 'dinheiro' as string | null,
    membro_id: null as string | null,
    valor: 0,
});

function adicionarEnvelope(): void {
    if (!novo.membro_id || novo.valor <= 0) {
        toastError('Escolha a pessoa e informe o valor.');

        return;
    }

    envelopes.value.push({
        tipo_id: Number(novo.tipo_id),
        forma: novo.forma ?? 'dinheiro',
        valor: novo.valor,
        membro_id: Number(novo.membro_id),
        membro_nome:
            props.membros.find((m) => m.value === novo.membro_id)?.label ?? '',
    });
    novo.membro_id = null;
    novo.valor = 0;
}

function emCentavos(valor: number): number {
    return Math.round(valor * 100);
}

const total = computed(() => {
    const celulas = Object.values(grade).reduce(
        (soma, valor) => soma + emCentavos(valor),
        0,
    );

    return (
        (celulas +
            envelopes.value.reduce((s, e) => s + emCentavos(e.valor), 0)) /
        100
    );
});

function totalDoTipo(tipoId: number): number {
    const celulas = props.formas.reduce(
        (soma, forma) =>
            soma + emCentavos(grade[`${tipoId}|${forma.value}`] ?? 0),
        0,
    );

    return (
        (celulas +
            envelopes.value
                .filter((e) => e.tipo_id === tipoId)
                .reduce((s, e) => s + emCentavos(e.valor), 0)) /
        100
    );
}

const salvando = useForm({ itens: [] as object[] });

function salvar(depois?: () => void): void {
    const celulas = Object.entries(grade)
        .filter(([, valor]) => valor > 0)
        .map(([chave, valor]) => {
            const [tipo_id, forma] = chave.split('|');

            return { tipo_id: Number(tipo_id), forma, valor, membro_id: null };
        });

    salvando
        .transform(() => ({
            itens: [
                ...celulas,
                ...envelopes.value.map(
                    ({ tipo_id, forma, valor, membro_id }) => ({
                        tipo_id,
                        forma,
                        valor,
                        membro_id,
                    }),
                ),
            ],
        }))
        .put(contagensRoutes.itens.url(props.contagem.id), {
            preserveScroll: true,
            onSuccess: () => depois?.(),
            onError: () => toastError('Confira os valores informados.'),
        });
}

function acao(url: string): void {
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
        },
    );
}
</script>

<template>
    <Head title="Contagem do culto" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="`Contagem de ${formatarData(contagem.data)}`"
            eyebrow="Financeiro"
            :description="contagem.conta_nome ?? ''"
        >
            <template #actions>
                <StatusTag
                    :tone="contagem.status === 'lancada' ? 'success' : 'info'"
                >
                    {{ contagem.status_rotulo }}
                </StatusTag>
            </template>
        </PageHero>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th v-for="forma in formas" :key="forma.value">
                                {{ forma.label }}
                            </th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="tipo in tipos" :key="tipo.id">
                            <td class="font-medium">{{ tipo.nome }}</td>
                            <td
                                v-for="forma in formas"
                                :key="forma.value"
                                class="min-w-36"
                            >
                                <MoneyInput
                                    v-if="editavel"
                                    :model-value="
                                        grade[`${tipo.id}|${forma.value}`]
                                    "
                                    @update:model-value="
                                        grade[`${tipo.id}|${forma.value}`] =
                                            $event
                                    "
                                />
                                <span v-else class="tabular-nums">
                                    {{
                                        formatarMoeda(
                                            grade[
                                                `${tipo.id}|${forma.value}`
                                            ] ?? 0,
                                        )
                                    }}
                                </span>
                            </td>
                            <td class="text-right font-medium tabular-nums">
                                {{ formatarMoeda(totalDoTipo(tipo.id)) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                class="border-t border-border p-4 text-right text-lg font-semibold tabular-nums"
            >
                Total da contagem: {{ formatarMoeda(total) }}
            </p>
        </section>

        <section
            v-if="membros.length > 0"
            class="adm-card flex flex-col gap-3 p-5"
        >
            <h2 class="adm-title text-sm">Envelopes com nome</h2>
            <ul class="flex flex-col gap-2 text-sm">
                <li
                    v-for="(envelope, indice) in envelopes"
                    :key="indice"
                    class="flex items-center justify-between gap-3"
                >
                    <span>
                        {{ envelope.membro_nome }} ·
                        {{ tipos.find((t) => t.id === envelope.tipo_id)?.nome }}
                    </span>
                    <span class="flex items-center gap-3 tabular-nums">
                        {{ formatarMoeda(envelope.valor) }}
                        <button
                            v-if="editavel"
                            type="button"
                            class="text-destructive"
                            aria-label="Remover envelope"
                            @click="envelopes.splice(indice, 1)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </span>
                </li>
            </ul>
            <div v-if="editavel" class="grid items-end gap-3 sm:grid-cols-5">
                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="novo.membro_id"
                        label="Pessoa"
                        :opcoes="membros"
                    />
                </div>
                <CampoSelect
                    v-model="novo.tipo_id"
                    label="Tipo"
                    :opcoes="
                        tipos.map((t) => ({
                            value: String(t.id),
                            label: t.nome,
                        }))
                    "
                    :rotulo-vazio="null"
                />
                <div>
                    <label class="field-label">Valor</label>
                    <MoneyInput v-model="novo.valor" />
                </div>
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2.5 text-sm font-medium"
                    @click="adicionarEnvelope"
                >
                    Adicionar
                </button>
            </div>
        </section>

        <section class="adm-card flex flex-wrap items-center gap-3 p-5">
            <p class="flex-1 text-sm text-muted-foreground">
                Contado por {{ contagem.primeiro_nome ?? '—' }}. Conferido por
                {{ contagem.segundo_nome ?? 'ninguém ainda' }}.
            </p>
            <button
                v-if="editavel"
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                :disabled="salvando.processing"
                @click="salvar()"
            >
                Salvar contagem
            </button>
            <button
                v-if="editavel && contagem.contado_por_1 !== usuario_id"
                type="button"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                @click="
                    salvar(() =>
                        acao(contagensRoutes.conferir.url(contagem.id)),
                    )
                "
            >
                Conferir
            </button>
            <button
                v-if="pode_escrever && contagem.status === 'conferida'"
                type="button"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                @click="acao(contagensRoutes.lancar.url(contagem.id))"
            >
                Lançar no financeiro
            </button>
        </section>
    </div>
</template>
