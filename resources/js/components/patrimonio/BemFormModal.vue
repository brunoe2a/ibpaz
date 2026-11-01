<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import { useSwal } from '@/composables/useSwal';
import patrimonio from '@/routes/patrimonio';

type Opcao = { value: string; label: string };

export type OpcoesDoBem = {
    categorias: Opcao[];
    setores: (Opcao & { congregacao_id: number })[];
    congregacoes: Opcao[];
    formas: Opcao[];
    departamentos: Opcao[];
    membros: Opcao[];
    fornecedores: Opcao[];
    congregacao_padrao: number | null;
};

export type BemEditavel = {
    id: number;
    nome: string;
    descricao: string | null;
    marca: string | null;
    modelo: string | null;
    numero_serie: string | null;
    categoria_id: number | null;
    departamento_id: number | null;
    responsavel_membro_id: number | null;
    fornecedor_id: number | null;
    forma_aquisicao: string;
    doador: string | null;
    documento: string | null;
    data_aquisicao: string | null;
    garantia_ate: string | null;
    valor_aquisicao: string | null;
};

const props = defineProps<{
    open: boolean;
    bem?: BemEditavel;
    opcoes: OpcoesDoBem;
}>();

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const texto = (valor: number | string | null | undefined): string | null =>
    valor != null ? String(valor) : null;

const form = useForm({
    congregacao_id: null as string | null,
    categoria_id: null as string | null,
    nome: '',
    descricao: null as string | null,
    marca: null as string | null,
    modelo: null as string | null,
    numero_serie: null as string | null,
    setor_id: null as string | null,
    departamento_id: null as string | null,
    responsavel_membro_id: null as string | null,
    fornecedor_id: null as string | null,
    forma_aquisicao: 'compra' as string | null,
    doador: null as string | null,
    documento: null as string | null,
    data_aquisicao: null as string | null,
    garantia_ate: null as string | null,
    valor_aquisicao: 0 as number | string,
});

const rotuloDoBotao = computed(() => {
    if (props.bem) {
        return form.processing ? 'Salvando...' : 'Salvar alterações';
    }

    return form.processing ? 'Salvando...' : 'Salvar';
});

const setoresDoFormulario = computed(() =>
    props.opcoes.setores.filter(
        (setor) => String(setor.congregacao_id) === form.congregacao_id,
    ),
);

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        const b = props.bem;
        form.clearErrors();
        form.congregacao_id = texto(props.opcoes.congregacao_padrao);
        form.categoria_id = texto(b?.categoria_id);
        form.nome = b?.nome ?? '';
        form.descricao = b?.descricao ?? null;
        form.marca = b?.marca ?? null;
        form.modelo = b?.modelo ?? null;
        form.numero_serie = b?.numero_serie ?? null;
        form.setor_id = null;
        form.departamento_id = texto(b?.departamento_id);
        form.responsavel_membro_id = texto(b?.responsavel_membro_id);
        form.fornecedor_id = texto(b?.fornecedor_id);
        form.forma_aquisicao = b?.forma_aquisicao ?? 'compra';
        form.doador = b?.doador ?? null;
        form.documento = b?.documento ?? null;
        form.data_aquisicao = b?.data_aquisicao ?? null;
        form.garantia_ate = b?.garantia_ate ?? null;
        form.valor_aquisicao = b?.valor_aquisicao ?? 0;
    },
);

// Trocar a congregação invalida o setor escolhido: ele pertence a outra.
watch(
    () => form.congregacao_id,
    () => {
        form.setor_id = null;
    },
);

function salvar(): void {
    const opcoesDeEnvio = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    if (props.bem) {
        // Mudar de congregação ou setor é transferência: tem tela e histórico próprios.
        form.transform((dados) => {
            const enviados: Record<string, unknown> = { ...dados };
            delete enviados.congregacao_id;
            delete enviados.setor_id;

            return enviados;
        }).put(patrimonio.update.url(props.bem.id), opcoesDeEnvio);

        return;
    }

    form.transform((dados) => dados).post(
        patrimonio.store.url(),
        opcoesDeEnvio,
    );
}
</script>

<template>
    <Modal
        :open="open"
        :title="bem ? 'Editar bem' : 'Novo bem'"
        :eyebrow="bem ? 'Dados cadastrais' : undefined"
        max-width="2xl"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <CampoSelect
                    v-if="!bem && opcoes.congregacoes.length > 1"
                    v-model="form.congregacao_id"
                    label="Congregação"
                    :opcoes="opcoes.congregacoes"
                    :rotulo-vazio="null"
                    :error="form.errors.congregacao_id"
                />
                <CampoSelect
                    v-model="form.categoria_id"
                    label="Categoria"
                    :opcoes="opcoes.categorias"
                    rotulo-vazio="Escolha"
                    :error="form.errors.categoria_id"
                />
                <CampoSelect
                    v-if="!bem"
                    v-model="form.setor_id"
                    label="Setor"
                    :opcoes="setoresDoFormulario"
                    rotulo-vazio="Sem setor"
                    :error="form.errors.setor_id"
                />
                <CampoSelect
                    v-model="form.forma_aquisicao"
                    label="Como chegou"
                    :opcoes="opcoes.formas"
                    :rotulo-vazio="null"
                    :error="form.errors.forma_aquisicao"
                />
                <CampoTexto
                    v-if="form.forma_aquisicao === 'doacao'"
                    v-model="form.doador"
                    label="Doador"
                    :error="form.errors.doador"
                />
                <div>
                    <label class="field-label">Valor</label>
                    <MoneyInput v-model="form.valor_aquisicao" />
                </div>
            </div>

            <template v-if="bem">
                <div class="grid gap-4 sm:grid-cols-2">
                    <CampoTexto
                        v-model="form.marca"
                        label="Marca"
                        :error="form.errors.marca"
                    />
                    <CampoTexto
                        v-model="form.modelo"
                        label="Modelo"
                        :error="form.errors.modelo"
                    />
                    <CampoTexto
                        v-model="form.numero_serie"
                        label="Número de série"
                        :error="form.errors.numero_serie"
                    />
                    <CampoTexto
                        v-model="form.documento"
                        label="Documento (nota fiscal)"
                        :error="form.errors.documento"
                    />
                    <CampoSelect
                        v-model="form.departamento_id"
                        label="Departamento"
                        :opcoes="opcoes.departamentos"
                        rotulo-vazio="Nenhum"
                        :error="form.errors.departamento_id"
                    />
                    <CampoSelect
                        v-model="form.responsavel_membro_id"
                        label="Responsável"
                        :opcoes="opcoes.membros"
                        rotulo-vazio="Nenhum"
                        :error="form.errors.responsavel_membro_id"
                    />
                    <CampoSelect
                        v-model="form.fornecedor_id"
                        label="Fornecedor"
                        :opcoes="opcoes.fornecedores"
                        rotulo-vazio="Nenhum"
                        :error="form.errors.fornecedor_id"
                    />
                    <CampoData
                        v-model="form.data_aquisicao"
                        label="Data de aquisição"
                        :error="form.errors.data_aquisicao"
                    />
                    <CampoData
                        v-model="form.garantia_ate"
                        label="Garantia até"
                        :error="form.errors.garantia_ate"
                    />
                </div>
                <CampoArea
                    v-model="form.descricao"
                    label="Descrição"
                    :error="form.errors.descricao"
                />
                <p class="text-xs text-muted-foreground">
                    Para mudar de setor ou de congregação, use Transferir na
                    ficha do bem: o movimento fica no histórico.
                </p>
            </template>
            <p v-else class="text-xs text-muted-foreground">
                Compra paga pela tesouraria não entra aqui: ela aparece em
                Aguardando tombamento.
            </p>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="emit('close')"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="form.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvar"
            >
                {{ rotuloDoBotao }}
            </button>
        </template>
    </Modal>
</template>
