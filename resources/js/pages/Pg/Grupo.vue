<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Pencil } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import Abas from '@/components/Abas.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import GraficoCard from '@/components/GraficoCard.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import PgFormModal from '@/components/pg/PgFormModal.vue';
import PessoaSelect from '@/components/PessoaSelect.vue';
import type { PessoaEncontrada } from '@/components/PessoaSelect.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { linkDoWaze, linkDoWhatsApp } from '@/lib/localizacaoPg';
import { formatarData } from '@/lib/mascaras';
import pg from '@/routes/pg';

type Opcao = { value: string; label: string };

type Participante = {
    id: number;
    nome: string | null;
    entrada: string;
    saida: string | null;
};

const props = defineProps<{
    grupo: {
        id: number;
        nome: string;
        status: string;
        status_rotulo: string;
        regiao: string | null;
        regiao_id: number | null;
        congregacao_id: number;
        publico: string;
        dia_semana: number | null;
        horario: string | null;
        anfitriao_membro_id: number | null;
        anfitriao: string | null;
        endereco: string | null;
        bairro: string | null;
        cidade: string | null;
        lat: string | null;
        lng: string | null;
        inicio_em: string;
        multiplicado_em: string | null;
    };
    ve_endereco: boolean;
    lideres: {
        id: number;
        nome: string | null;
        papel: string;
        inicio: string;
        fim: string | null;
    }[];
    participantes: Participante[];
    reunioes: {
        id: number;
        data: string;
        realizada: boolean;
        motivo: string | null;
        tema: string | null;
        total: number;
        pedidos_oracao: string | null;
    }[];
    evolucao: { rotulos: string[]; valores: number[] };
    membros: Opcao[];
    regioes: Opcao[];
    publicos: Opcao[];
    outros_grupos: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'PG', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmAction, toastError } = useSwal();

const aba = ref('reunioes');
const modalEdicao = ref(false);

const ativos = computed(() => props.participantes.filter((p) => !p.saida));

function aoFalhar(erros: Record<string, string>): void {
    toastError(Object.values(erros)[0]);
}

function incluir(pessoa: PessoaEncontrada, confirmar = false): void {
    router.post(
        pg.participantes.store.url(props.grupo.id),
        { tipo: pessoa.tipo, pessoa_id: pessoa.id, confirmar },
        {
            preserveScroll: true,
            onError: async (erros) => {
                if (erros.confirmar) {
                    if (
                        await confirmAction(
                            'Já está em outro PG',
                            erros.confirmar,
                            'Incluir',
                        )
                    ) {
                        incluir(pessoa, true);
                    }

                    return;
                }

                aoFalhar(erros);
            },
        },
    );
}

function saida(participante: Participante): void {
    router.post(
        pg.participantes.saida.url({
            grupo: props.grupo.id,
            participante: participante.id,
        }),
        {},
        { preserveScroll: true },
    );
}

const lider = useForm({
    membro_id: null as string | null,
    papel: 'lider' as string | null,
});

function salvarLider(): void {
    lider.post(pg.lideres.store.url(props.grupo.id), {
        preserveScroll: true,
        onError: aoFalhar,
        onSuccess: () => lider.reset('membro_id'),
    });
}

const multiplicando = ref(false);
const novo = useForm({
    nome: '',
    lider_membro_id: null as string | null,
    anfitriao_membro_id: null as string | null,
    endereco: null as string | null,
    bairro: null as string | null,
    cidade: null as string | null,
    participantes: [] as number[],
});

function alternar(id: number, vai: boolean): void {
    novo.participantes = vai
        ? [...novo.participantes, id]
        : novo.participantes.filter((item) => item !== id);
}

function multiplicar(): void {
    novo.post(pg.multiplicar.url(props.grupo.id), {
        onError: aoFalhar,
        onSuccess: () => {
            multiplicando.value = false;
        },
    });
}

const encerrando = ref(false);
const destinos = reactive<Record<number, string>>({});

function encerrar(): void {
    router.post(
        pg.encerrar.url(props.grupo.id),
        {
            destinos: Object.fromEntries(
                ativos.value.map((p) => [p.id, destinos[p.id] || null]),
            ),
        },
        {
            preserveScroll: true,
            onError: aoFalhar,
            onSuccess: () => {
                encerrando.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="grupo.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="grupo.nome"
            eyebrow="PG"
            :description="grupo.regiao ?? ''"
        >
            <template #actions>
                <StatusTag tone="info">{{ grupo.status_rotulo }}</StatusTag>
                <Link
                    v-if="pode('pequenos-grupos.cadastrar')"
                    :href="pg.reunioes.lancar.url(grupo.id)"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Lançar relatório
                </Link>
                <button
                    v-if="pode('pequenos-grupos.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                    @click="modalEdicao = true"
                >
                    <Pencil class="size-4" />
                    Editar PG
                </button>
                <template
                    v-if="
                        pode('pequenos-grupos.editar') &&
                        grupo.status !== 'encerrado'
                    "
                >
                    <button
                        type="button"
                        class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                        @click="multiplicando = true"
                    >
                        Multiplicar
                    </button>
                    <button
                        type="button"
                        class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                        @click="encerrando = true"
                    >
                        Encerrar
                    </button>
                </template>
            </template>
        </PageHero>

        <section class="adm-card p-5 text-sm">
            <p v-if="ve_endereco">
                {{ grupo.endereco }} {{ grupo.bairro }} {{ grupo.cidade }}
                <template v-if="grupo.anfitriao">
                    · Anfitrião: {{ grupo.anfitriao }}
                </template>
            </p>
            <p
                v-if="ve_endereco && grupo.lat && grupo.lng"
                class="mt-2 flex flex-wrap gap-4 text-[13px] font-medium"
            >
                <a
                    :href="linkDoWaze(grupo.lat, grupo.lng)"
                    target="_blank"
                    rel="noopener"
                    class="text-primary"
                >
                    Abrir no Waze
                </a>
                <a
                    :href="linkDoWhatsApp(grupo.nome, grupo.lat, grupo.lng)"
                    target="_blank"
                    rel="noopener"
                    class="text-primary"
                >
                    Compartilhar no WhatsApp
                </a>
            </p>
            <p v-else class="text-muted-foreground">
                O endereço é visível para quem participa ou lidera.
            </p>
        </section>

        <Abas
            v-model="aba"
            :abas="[
                { id: 'reunioes', rotulo: 'Reuniões' },
                { id: 'participantes', rotulo: 'Participantes' },
                { id: 'lideres', rotulo: 'Líderes' },
                { id: 'evolucao', rotulo: 'Evolução' },
            ]"
        />

        <section v-if="aba === 'reunioes'" class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Tema</th>
                        <th class="text-right">Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="reuniao in reunioes" :key="reuniao.id">
                        <tr>
                            <td>{{ formatarData(reuniao.data) }}</td>
                            <td>
                                {{
                                    reuniao.realizada
                                        ? reuniao.tema
                                        : `Não realizada: ${reuniao.motivo}`
                                }}
                            </td>
                            <td class="text-right">{{ reuniao.total }}</td>
                            <td class="text-right whitespace-nowrap">
                                <Link
                                    v-if="pode('pequenos-grupos.cadastrar')"
                                    :href="
                                        pg.reunioes.lancar.url(grupo.id, {
                                            query: { data: reuniao.data },
                                        })
                                    "
                                    class="mr-3 text-[13px] font-medium text-primary"
                                >
                                    Corrigir
                                </Link>
                                <a
                                    :href="
                                        pg.reunioes.pdf.url({
                                            grupo: grupo.id,
                                            reuniao: reuniao.id,
                                        })
                                    "
                                    class="text-[13px] font-medium text-primary"
                                >
                                    PDF
                                </a>
                            </td>
                        </tr>
                        <tr v-if="reuniao.pedidos_oracao">
                            <td
                                colspan="4"
                                class="text-[13px] text-muted-foreground"
                            >
                                Oração: {{ reuniao.pedidos_oracao }}
                            </td>
                        </tr>
                    </template>
                    <tr v-if="reunioes.length === 0">
                        <td
                            colspan="4"
                            class="py-10 text-center text-[13px] text-muted-foreground"
                        >
                            Nenhum relatório ainda.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section
            v-else-if="aba === 'participantes'"
            class="adm-card flex flex-col gap-3 p-5"
        >
            <PessoaSelect
                v-if="pode('pequenos-grupos.cadastrar')"
                label="Incluir participante"
                @selecionar="incluir"
            />
            <div
                v-for="participante in participantes"
                :key="participante.id"
                class="flex justify-between gap-3 text-sm"
                :class="{ 'opacity-50': participante.saida }"
            >
                <span>{{ participante.nome }}</span>
                <span class="flex items-center gap-3 text-muted-foreground">
                    {{ formatarData(participante.entrada) }}
                    <template v-if="participante.saida">
                        a {{ formatarData(participante.saida) }}
                    </template>
                    <button
                        v-else-if="pode('pequenos-grupos.editar')"
                        type="button"
                        class="text-[13px] font-medium text-destructive"
                        @click="saida(participante)"
                    >
                        Saída
                    </button>
                </span>
            </div>
        </section>

        <section
            v-else-if="aba === 'lideres'"
            class="adm-card flex flex-col gap-3 p-5"
        >
            <div
                v-for="item in lideres"
                :key="item.id"
                class="flex justify-between gap-3 text-sm"
                :class="{ 'opacity-50': item.fim }"
            >
                <span>{{ item.nome }} · {{ item.papel }}</span>
                <span class="text-muted-foreground">
                    {{ formatarData(item.inicio) }}
                    <template v-if="item.fim">
                        a {{ formatarData(item.fim) }}
                    </template>
                </span>
            </div>
            <form
                v-if="pode('pequenos-grupos.cadastrar')"
                class="grid gap-3 sm:grid-cols-3"
                @submit.prevent="salvarLider"
            >
                <CampoSelect
                    v-model="lider.membro_id"
                    label="Membro"
                    :opcoes="membros"
                />
                <CampoSelect
                    v-model="lider.papel"
                    label="Papel"
                    :opcoes="[
                        { value: 'lider', label: 'Líder' },
                        { value: 'auxiliar', label: 'Auxiliar' },
                        { value: 'em_formacao', label: 'Em formação' },
                    ]"
                    :rotulo-vazio="null"
                />
                <button
                    type="submit"
                    class="self-end rounded-[10px] border border-border px-3 py-2.5 text-sm font-medium"
                >
                    Definir
                </button>
            </form>
        </section>

        <GraficoCard
            v-else
            titulo="Presença por reunião"
            tipo="linha"
            :rotulos="evolucao.rotulos"
            :series="[{ nome: 'Total', valores: evolucao.valores }]"
        />
    </div>

    <Modal
        :open="multiplicando"
        title="Multiplicar PG"
        max-width="2xl"
        @close="multiplicando = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="multiplicar">
            <CampoTexto
                v-model="novo.nome"
                label="Nome do PG novo"
                :error="novo.errors.nome"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoSelect
                    v-model="novo.lider_membro_id"
                    label="Novo líder"
                    :opcoes="membros"
                    :error="novo.errors.lider_membro_id"
                />
                <CampoSelect
                    v-model="novo.anfitriao_membro_id"
                    label="Novo anfitrião"
                    :opcoes="membros"
                    rotulo-vazio="A definir"
                />
            </div>
            <CampoTexto v-model="novo.endereco" label="Endereço" />
            <div>
                <p class="field-label mb-2">Quem vai para o PG novo</p>
                <CheckboxField
                    v-for="participante in ativos"
                    :key="participante.id"
                    :model-value="novo.participantes.includes(participante.id)"
                    :label="participante.nome ?? ''"
                    @update:model-value="alternar(participante.id, $event)"
                />
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="novo.processing"
            >
                Multiplicar
            </button>
        </form>
    </Modal>

    <Modal :open="encerrando" title="Encerrar PG" @close="encerrando = false">
        <div class="flex flex-col gap-4">
            <p class="text-sm text-muted-foreground">
                Escolha o destino de cada participante. Sem destino, fica
                registrada a saída.
            </p>
            <div
                v-for="participante in ativos"
                :key="participante.id"
                class="flex items-center justify-between gap-3 text-sm"
            >
                <span>{{ participante.nome }}</span>
                <div class="w-48">
                    <SimpleSelect
                        :model-value="destinos[participante.id] ?? ''"
                        :options="outros_grupos"
                        allow-empty
                        empty-label="Saída"
                        placeholder="Saída"
                        @update:model-value="
                            destinos[participante.id] = $event ?? ''
                        "
                    />
                </div>
            </div>
            <button
                type="button"
                class="rounded-[10px] bg-destructive px-4 py-2.5 text-sm font-medium text-white"
                @click="encerrar"
            >
                Encerrar PG
            </button>
        </div>
    </Modal>

    <PgFormModal
        :open="modalEdicao"
        :grupo="grupo"
        :regioes="regioes"
        :publicos="publicos"
        :membros="membros"
        :ve-endereco="ve_endereco"
        @close="modalEdicao = false"
    />
</template>
