<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import RadioField from '@/components/RadioField.vue';
import RichTextField from '@/components/RichTextField.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as campanhasRoutes from '@/routes/campanhas';

type Opcao = { value: string; label: string };

type Publico = {
    congregacao_id: number | null;
    departamento_ids: number[];
    pg_id: string | null;
    pg_regiao_id: string | null;
    pg_lideres: boolean;
    pg_supervisores: boolean;
    ebd_classe_id: string | null;
    ebd_professores: boolean;
    sexo: string | null;
    idade_min: number | null;
    idade_max: number | null;
    aniversariantes_mes: boolean;
    incluir_membros: boolean;
    incluir_visitantes: boolean;
    incluir_congregados: boolean;
};

const props = defineProps<{
    campanha: {
        id: number;
        assunto: string;
        corpo: string;
        canal: string;
        whatsapp_conexao_id: number | null;
        publico: Partial<Publico>;
    } | null;
    congregacoes: OpcaoCongregacao[];
    departamentos: Opcao[];
    sexos: Opcao[];
    classes_ebd: Opcao[];
    pgs: Opcao[];
    regioes_pg: Opcao[];
    conexoes: Opcao[];
    somente_departamento: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Campanhas', href: '/comunicacao/campanhas' },
            { title: 'Mensagem', href: '#' },
        ],
    },
});

const { veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const barra = [
    [{ header: [1, 2, 3, false] }],
    ['bold', 'italic', 'underline', 'strike'],
    [{ color: [] }, { background: [] }],
    [{ list: 'ordered' }, { list: 'bullet' }],
    [{ align: [] }],
    ['link', 'image', 'blockquote'],
    ['clean'],
];

const form = useForm({
    canal: props.campanha?.canal ?? 'email',
    whatsapp_conexao_id:
        props.campanha?.whatsapp_conexao_id?.toString() ??
        props.conexoes[0]?.value ??
        (null as string | null),
    assunto: props.campanha?.assunto ?? '',
    corpo: props.campanha?.corpo ?? (null as string | null),
    publico: {
        congregacao_id: null,
        departamento_ids: [],
        pg_id: null,
        pg_regiao_id: null,
        pg_lideres: false,
        pg_supervisores: false,
        ebd_classe_id: null,
        ebd_professores: false,
        sexo: null,
        idade_min: null,
        idade_max: null,
        aniversariantes_mes: false,
        incluir_membros: true,
        incluir_visitantes: false,
        incluir_congregados: false,
        ...props.campanha?.publico,
    } as Publico,
});

const resumo = ref<{
    total: number;
    recebem: number;
    sem_contato: number;
    optout: number;
} | null>(null);
let espera: ReturnType<typeof setTimeout> | undefined;

function cookieCsrf(): string {
    const valor = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1];

    return valor ? decodeURIComponent(valor) : '';
}

async function contar(): Promise<void> {
    try {
        const resposta = await fetch(campanhasRoutes.resumo.url(), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': cookieCsrf(),
            },
            body: JSON.stringify({ publico: form.publico, canal: form.canal }),
        });

        resumo.value = resposta.ok ? await resposta.json() : null;
    } catch {
        resumo.value = null;
    }
}

watch(
    () => [form.publico, form.canal],
    () => {
        clearTimeout(espera);
        espera = setTimeout(() => void contar(), 300);
    },
    { deep: true, immediate: true },
);

onBeforeUnmount(() => clearTimeout(espera));

const textoDoResumo = computed(() => {
    if (resumo.value === null) {
        return 'Calculando...';
    }

    const { recebem, sem_contato, optout } = resumo.value;

    const contato = form.canal === 'email' ? 'e-mail' : 'celular';

    return `Recebem: ${recebem}. Sem ${contato}: ${sem_contato}. Pediram para não receber: ${optout}.`;
});

function alternarDepartamento(id: number, marcado: boolean): void {
    const lista = form.publico.departamento_ids;

    form.publico.departamento_ids = marcado
        ? [...lista, id]
        : lista.filter((item) => item !== id);
}

function salvar(): void {
    const aoFalhar = () => toastError('Confira os campos destacados.');

    if (props.campanha) {
        form.put(campanhasRoutes.update.url(props.campanha.id), {
            onError: aoFalhar,
        });

        return;
    }

    form.post(campanhasRoutes.store.url(), { onError: aoFalhar });
}
</script>

<template>
    <Head title="Mensagem" />

    <form class="flex flex-col gap-6 p-4 sm:p-6" @submit.prevent="salvar">
        <PageHero
            title="Nova "
            title-accent="mensagem"
            description="Use {nome}, {primeiro_nome} e {congregacao} para personalizar."
        />

        <div class="grid gap-6 xl:grid-cols-[2fr_1fr]">
            <section class="adm-card flex flex-col gap-4 p-5">
                <RadioField
                    v-if="conexoes.length > 0"
                    v-model="form.canal"
                    :options="[
                        { value: 'email', label: 'E-mail' },
                        { value: 'whatsapp', label: 'WhatsApp' },
                    ]"
                    orientation="horizontal"
                />
                <CampoSelect
                    v-if="form.canal === 'whatsapp'"
                    v-model="form.whatsapp_conexao_id"
                    label="Conexão"
                    :opcoes="conexoes"
                    :rotulo-vazio="null"
                    :error="form.errors.whatsapp_conexao_id"
                />
                <CampoTexto
                    v-model="form.assunto"
                    :label="
                        form.canal === 'email' ? 'Assunto' : 'Título interno'
                    "
                    :error="form.errors.assunto"
                />
                <CampoArea
                    v-if="form.canal === 'whatsapp'"
                    v-model="form.corpo"
                    label="Mensagem"
                    :linhas="8"
                    dica="Só texto. Comece com {primeiro_nome}: mensagem idêntica para centenas de pessoas é o que mais chama atenção do WhatsApp."
                    :error="form.errors.corpo"
                />
                <RichTextField
                    v-else
                    v-model="form.corpo"
                    label="Mensagem"
                    :toolbar="barra"
                    :error="form.errors.corpo"
                />
            </section>

            <section class="adm-card flex flex-col gap-4 p-5">
                <p class="adm-eyebrow">Quem recebe</p>

                <div v-if="veTodasCongregacoes">
                    <label class="field-label">Congregação</label>
                    <CongregacaoSelect
                        v-model="form.publico.congregacao_id"
                        :congregacoes="congregacoes"
                        permitir-todas
                    />
                </div>

                <div class="flex flex-col gap-2">
                    <p class="field-label">
                        {{
                            somente_departamento
                                ? 'Seus departamentos'
                                : 'Departamentos (vazio é a igreja toda)'
                        }}
                    </p>
                    <div class="flex max-h-48 flex-col gap-2 overflow-y-auto">
                        <CheckboxField
                            v-for="departamento in departamentos"
                            :key="departamento.value"
                            :model-value="
                                form.publico.departamento_ids.includes(
                                    Number(departamento.value),
                                )
                            "
                            :label="departamento.label"
                            @update:model-value="
                                alternarDepartamento(
                                    Number(departamento.value),
                                    $event,
                                )
                            "
                        />
                    </div>
                </div>

                <template v-if="!somente_departamento && pgs.length > 0">
                    <CampoSelect
                        v-model="form.publico.pg_id"
                        label="PG"
                        :opcoes="pgs"
                        rotulo-vazio="Todos"
                    />
                    <CampoSelect
                        v-model="form.publico.pg_regiao_id"
                        label="Região de PG"
                        :opcoes="regioes_pg"
                        rotulo-vazio="Todas"
                    />
                    <CheckboxField
                        v-model="form.publico.pg_lideres"
                        label="Só líderes de PG"
                    />
                    <CheckboxField
                        v-model="form.publico.pg_supervisores"
                        label="Só supervisores de PG"
                    />
                </template>
                <CampoSelect
                    v-if="!somente_departamento && classes_ebd.length > 0"
                    v-model="form.publico.ebd_classe_id"
                    label="Classe da EBD"
                    :opcoes="classes_ebd"
                    rotulo-vazio="Todas"
                />
                <CheckboxField
                    v-if="!somente_departamento && classes_ebd.length > 0"
                    v-model="form.publico.ebd_professores"
                    label="Só professores da EBD"
                />

                <CampoSelect
                    v-model="form.publico.sexo"
                    label="Sexo"
                    :opcoes="sexos"
                    rotulo-vazio="Todos"
                />

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="field-label">Idade mínima</label>
                        <input
                            v-model.number="form.publico.idade_min"
                            type="number"
                            min="0"
                            class="field-input"
                        />
                    </div>
                    <div>
                        <label class="field-label">Idade máxima</label>
                        <input
                            v-model.number="form.publico.idade_max"
                            type="number"
                            min="0"
                            class="field-input"
                        />
                    </div>
                </div>

                <CheckboxField
                    v-model="form.publico.aniversariantes_mes"
                    label="Só aniversariantes do mês"
                />
                <CheckboxField
                    v-model="form.publico.incluir_membros"
                    label="Membros ativos"
                />
                <template v-if="!somente_departamento">
                    <CheckboxField
                        v-model="form.publico.incluir_visitantes"
                        label="Visitantes que aceitaram contato"
                    />
                    <CheckboxField
                        v-model="form.publico.incluir_congregados"
                        label="Congregados que aceitaram contato"
                    />
                </template>

                <p class="rounded-lg bg-secondary p-3 text-[13px]">
                    {{ textoDoResumo }}
                </p>

                <button
                    type="submit"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                    :disabled="form.processing"
                >
                    Salvar rascunho
                </button>
            </section>
        </div>
    </form>
</template>
