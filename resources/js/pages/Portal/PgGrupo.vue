<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as portalPg from '@/routes/portal/pg';

const props = defineProps<{
    grupo: { id: number; nome: string };
    pode_lancar: boolean;
    hoje: string;
    sugestao_de_data: string;
    participantes: {
        id: number;
        nome: string | null;
        batizado: boolean;
        menor_12: boolean;
    }[];
    temas: {
        value: string;
        label: string;
        material_url: string | null;
    }[];
    reunioes: {
        id: number;
        data: string;
        realizada: boolean;
        total: number;
        tema: string | null;
        pedidos_oracao: string | null;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Meu portal', href: '/portal' },
            { title: 'PG', href: '#' },
        ],
    },
});

const { toastError } = useSwal();

const form = useForm({
    data_reuniao: props.sugestao_de_data as string | null,
    realizada: true,
    motivo_nao_realizada: null as string | null,
    tema_id: null as string | null,
    tema_livre: null as string | null,
    crentes_maiores_12: 0,
    crentes_menores_12: 0,
    nao_crentes_maiores_12: 0,
    nao_crentes_menores_12: 0,
    obs_presenca: null as string | null,
    obs_licao: null as string | null,
    pedidos_oracao: null as string | null,
    presentes: [] as number[],
});

// Só para mostrar. Quem calcula o total de verdade é o servidor.
const total = computed(
    () =>
        (form.crentes_maiores_12 || 0) +
        (form.crentes_menores_12 || 0) +
        (form.nao_crentes_maiores_12 || 0) +
        (form.nao_crentes_menores_12 || 0),
);

const material = computed(
    () => props.temas.find((t) => t.value === form.tema_id)?.material_url,
);

function sugerir(): void {
    const presentes = props.participantes.filter((p) =>
        form.presentes.includes(p.id),
    );
    const contar = (batizado: boolean, menor: boolean) =>
        presentes.filter((p) => p.batizado === batizado && p.menor_12 === menor)
            .length;

    form.crentes_maiores_12 = contar(true, false);
    form.crentes_menores_12 = contar(true, true);
    form.nao_crentes_maiores_12 = contar(false, false);
    form.nao_crentes_menores_12 = contar(false, true);
}

function marcar(id: number, presente: boolean): void {
    form.presentes = presente
        ? [...form.presentes, id]
        : form.presentes.filter((item) => item !== id);
    sugerir();
}

function enviar(): void {
    form.post(portalPg.lancar.url(props.grupo.id), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
    });
}

const visitante = useForm({ nome: '', celular: '' });
const cadastrando = ref(false);

function cadastrar(): void {
    visitante.post(portalPg.visitantes.url(props.grupo.id), {
        preserveScroll: true,
        onSuccess: () => {
            visitante.reset();
            cadastrando.value = false;
        },
    });
}

function saida(id: number): void {
    router.post(
        portalPg.saida.url({ grupo: props.grupo.id, participante: id }),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="grupo.nome" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <h1 class="adm-title text-xl">{{ grupo.nome }}</h1>

        <form
            v-if="pode_lancar"
            class="adm-card flex flex-col gap-4 p-4"
            @submit.prevent="enviar"
        >
            <h2 class="adm-title text-sm">Relatório da reunião</h2>
            <CampoData
                v-model="form.data_reuniao"
                label="Data"
                :error="form.errors.data_reuniao"
            />
            <CheckboxField
                v-model="form.realizada"
                label="A reunião aconteceu"
            />

            <template v-if="form.realizada">
                <CampoSelect
                    v-model="form.tema_id"
                    label="Tema"
                    :opcoes="temas"
                    rotulo-vazio="Outro tema"
                />
                <a
                    v-if="material"
                    :href="material"
                    class="text-sm font-medium text-primary"
                >
                    Baixar material
                </a>
                <CampoTexto
                    v-if="!form.tema_id"
                    v-model="form.tema_livre"
                    label="Qual tema"
                />

                <div>
                    <p class="field-label mb-2">Presença</p>
                    <div
                        v-for="participante in participantes"
                        :key="participante.id"
                        class="flex items-center justify-between gap-2"
                    >
                        <CheckboxField
                            :model-value="
                                form.presentes.includes(participante.id)
                            "
                            :label="participante.nome ?? ''"
                            @update:model-value="
                                marcar(participante.id, $event)
                            "
                        />
                        <button
                            type="button"
                            class="text-xs text-destructive"
                            @click="saida(participante.id)"
                        >
                            Saiu
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div
                        v-for="campo in [
                            {
                                chave: 'crentes_maiores_12',
                                rotulo: 'Crentes +12',
                            },
                            {
                                chave: 'crentes_menores_12',
                                rotulo: 'Crentes -12',
                            },
                            {
                                chave: 'nao_crentes_maiores_12',
                                rotulo: 'Não crentes +12',
                            },
                            {
                                chave: 'nao_crentes_menores_12',
                                rotulo: 'Não crentes -12',
                            },
                        ] as const"
                        :key="campo.chave"
                    >
                        <label class="field-label">{{ campo.rotulo }}</label>
                        <input
                            v-model.number="form[campo.chave]"
                            type="number"
                            min="0"
                            class="field-input"
                        />
                    </div>
                </div>
                <p class="text-sm font-medium">Total: {{ total }}</p>

                <CampoArea
                    v-model="form.obs_presenca"
                    label="Observações sobre a presença"
                />
                <CampoArea
                    v-model="form.obs_licao"
                    label="Impressões da lição"
                />
                <CampoArea
                    v-model="form.pedidos_oracao"
                    label="Pedidos de oração"
                />
            </template>

            <template v-else>
                <CampoTexto
                    v-model="form.motivo_nao_realizada"
                    label="Por que não aconteceu"
                />
                <InputError :message="form.errors.motivo_nao_realizada" />
            </template>

            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-4 text-base font-semibold text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Enviar relatório
            </button>
        </form>

        <section v-if="pode_lancar" class="adm-card flex flex-col gap-3 p-4">
            <button
                type="button"
                class="text-left text-sm font-medium text-primary"
                @click="cadastrando = !cadastrando"
            >
                Veio alguém novo? Cadastrar visitante
            </button>
            <form
                v-if="cadastrando"
                class="flex flex-col gap-3"
                @submit.prevent="cadastrar"
            >
                <CampoTexto
                    v-model="visitante.nome"
                    label="Nome"
                    :error="visitante.errors.nome"
                />
                <CampoTexto v-model="visitante.celular" label="Celular" />
                <button
                    type="submit"
                    class="rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                >
                    Cadastrar
                </button>
            </form>
        </section>

        <section class="adm-card flex flex-col gap-2 p-4 text-sm">
            <h2 class="adm-title text-sm">Relatórios</h2>
            <article v-for="reuniao in reunioes" :key="reuniao.id">
                <div class="flex justify-between gap-3">
                    <span>
                        {{ formatarData(reuniao.data) }} ·
                        {{ reuniao.realizada ? reuniao.tema : 'Não realizada' }}
                    </span>
                    <a
                        :href="
                            portalPg.pdf.url({
                                grupo: grupo.id,
                                reuniao: reuniao.id,
                            })
                        "
                        class="text-primary"
                    >
                        {{ reuniao.total }} · PDF
                    </a>
                </div>
                <p
                    v-if="reuniao.pedidos_oracao"
                    class="text-[13px] text-muted-foreground"
                >
                    {{ reuniao.pedidos_oracao }}
                </p>
            </article>
        </section>
    </div>
</template>
