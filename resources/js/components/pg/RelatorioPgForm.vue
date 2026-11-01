<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import { useSwal } from '@/composables/useSwal';

export type ParticipanteDoRelatorio = {
    id: number;
    nome: string | null;
    batizado: boolean;
    menor_12: boolean;
};

export type TemaDoRelatorio = {
    value: string;
    label: string;
    material_url: string | null;
    material_antes_url: string | null;
    material_depois_url: string | null;
};

export type RelatorioGravado = {
    realizada: boolean;
    motivo_nao_realizada: string | null;
    tema_id: number | null;
    tema_livre: string | null;
    crentes_maiores_12: number;
    crentes_menores_12: number;
    nao_crentes_maiores_12: number;
    nao_crentes_menores_12: number;
    obs_presenca: string | null;
    obs_licao: string | null;
    pedidos_oracao: string | null;
    presentes: number[];
};

const props = withDefaults(
    defineProps<{
        acao: string;
        data: string;
        participantes: ParticipanteDoRelatorio[];
        temas: TemaDoRelatorio[];
        textoDoBotao: string;
        /** Relatório já gravado nesta data: abre preenchido para correção. */
        inicial?: RelatorioGravado | null;
        /** Sem leitura do sigilo, a correção não mostra o que não pode ver. */
        esconderSigilo?: boolean;
    }>(),
    { inicial: null, esconderSigilo: false },
);

const emit = defineEmits<{ 'trocar-data': [data: string] }>();

const { toastError } = useSwal();

const form = useForm({
    data_reuniao: props.data as string | null,
    realizada: props.inicial?.realizada ?? true,
    motivo_nao_realizada: props.inicial?.motivo_nao_realizada ?? null,
    tema_id: props.inicial?.tema_id ? String(props.inicial.tema_id) : null,
    tema_livre: props.inicial?.tema_livre ?? null,
    crentes_maiores_12: props.inicial?.crentes_maiores_12 ?? 0,
    crentes_menores_12: props.inicial?.crentes_menores_12 ?? 0,
    nao_crentes_maiores_12: props.inicial?.nao_crentes_maiores_12 ?? 0,
    nao_crentes_menores_12: props.inicial?.nao_crentes_menores_12 ?? 0,
    obs_presenca: props.inicial?.obs_presenca ?? null,
    obs_licao: props.inicial?.obs_licao ?? null,
    pedidos_oracao: props.inicial?.pedidos_oracao ?? null,
    presentes: props.inicial?.presentes ?? [],
});

// Só para mostrar. Quem calcula o total de verdade é o servidor.
const total = computed(
    () =>
        (form.crentes_maiores_12 || 0) +
        (form.crentes_menores_12 || 0) +
        (form.nao_crentes_maiores_12 || 0) +
        (form.nao_crentes_menores_12 || 0),
);

const tema = computed(() => props.temas.find((t) => t.value === form.tema_id));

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

    // Na correção os números já foram ajustados à mão: a sugestão os apagaria.
    if (!props.inicial) {
        sugerir();
    }
}

function mudarData(data: string): void {
    form.data_reuniao = data;
    emit('trocar-data', data);
}

function enviar(): void {
    form.post(props.acao, {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <form class="adm-card flex flex-col gap-4 p-4" @submit.prevent="enviar">
        <h2 class="adm-title text-sm">Relatório da reunião</h2>
        <CampoData
            :model-value="form.data_reuniao"
            label="Data"
            :error="form.errors.data_reuniao"
            @update:model-value="mudarData"
        />
        <CheckboxField v-model="form.realizada" label="A reunião aconteceu" />

        <template v-if="form.realizada">
            <CampoSelect
                v-model="form.tema_id"
                label="Tema"
                :opcoes="temas"
                rotulo-vazio="Outro tema"
                :error="form.errors.tema_id"
            />
            <p
                v-if="tema"
                class="flex flex-wrap gap-4 text-sm font-medium text-primary"
            >
                <a v-if="tema.material_url" :href="tema.material_url">
                    Baixar material
                </a>
                <a
                    v-if="tema.material_antes_url"
                    :href="tema.material_antes_url"
                >
                    Material PRÉ
                </a>
                <a
                    v-if="tema.material_depois_url"
                    :href="tema.material_depois_url"
                >
                    Material PÓS
                </a>
            </p>
            <CampoTexto
                v-if="!form.tema_id"
                v-model="form.tema_livre"
                label="Qual tema"
            />

            <div v-if="!esconderSigilo">
                <p class="field-label mb-2">Presença</p>
                <div
                    v-for="participante in participantes"
                    :key="participante.id"
                    class="flex items-center justify-between gap-2"
                >
                    <CheckboxField
                        :model-value="form.presentes.includes(participante.id)"
                        :label="participante.nome ?? ''"
                        @update:model-value="marcar(participante.id, $event)"
                    />
                    <slot name="participante" :participante="participante" />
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
                v-if="!esconderSigilo"
                v-model="form.obs_presenca"
                label="Observações sobre a presença"
            />
            <CampoArea v-model="form.obs_licao" label="Impressões da lição" />
            <CampoArea
                v-if="!esconderSigilo"
                v-model="form.pedidos_oracao"
                label="Pedidos de oração"
            />
            <p v-else class="text-[13px] text-muted-foreground">
                A lista de presença, as observações de presença e os pedidos de
                oração ficam como estão. Você não tem acesso a eles.
            </p>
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
            {{ textoDoBotao }}
        </button>
    </form>
</template>
