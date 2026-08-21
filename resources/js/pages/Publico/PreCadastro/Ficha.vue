<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Baby,
    Camera,
    ChevronLeft,
    ChevronRight,
    Church,
    ClipboardCheck,
    HeartHandshake,
    Info,
    MapPin,
    Plus,
    Send,
    Trash2,
    UserRound,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import SecaoFicha from '@/components/ficha/SecaoFicha.vue';
import InputError from '@/components/InputError.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { useSwal } from '@/composables/useSwal';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import {
    formatarCep,
    formatarCpf,
    formatarTelefone,
    UNIDADES_FEDERATIVAS,
} from '@/lib/mascaras';
import * as preCadastro from '@/routes/pre-cadastro';
import type { FilhoDaFicha } from '@/types/ficha';
import { MASCARA_CEP, MASCARA_TELEFONE } from '@/types/ficha';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{
    identificado: boolean;
    ficha: Record<string, unknown> & {
        cpf: string;
        congregacao_id: string | null;
        filhos: FilhoDaFicha[];
    };
    congregacoes: Array<{ value: string; label: string }>;
    congregacao_padrao: string;
    opcoes: {
        sexos: Array<{ value: string; label: string }>;
        estados_civis: Array<{ value: string; label: string }>;
        escolaridades: Array<{ value: string; label: string }>;
    };
}>();

/** Todo campo de texto/data/enum da ficha chega como string ou null. */
function texto(campo: string): string {
    const valor = props.ficha[campo];

    return typeof valor === 'string' ? valor : '';
}

/**
 * `pertence_pg` é booleano de verdade quando a ficha vem de um registro
 * existente (o Eloquent faz `cast: 'boolean'`) e `null` na ficha em branco —
 * mas o resto da resposta é texto, e um `v-if`/`Boolean()` ingênuo quebra o
 * dia em que esse campo também passar a chegar como `'0'`/`'1'` (`'0'` é
 * truthy em JavaScript). Em vez de confiar no tipo específico que o backend
 * manda hoje, esta conversão aceita as duas formas.
 */
function paraBooleano(valor: unknown): boolean {
    return valor === true || valor === '1' || valor === 1;
}

const opcoesUf = UNIDADES_FEDERATIVAS.map((uf) => ({ value: uf, label: uf }));

const form = useForm({
    congregacao_id: texto('congregacao_id') || props.congregacao_padrao,
    nome: texto('nome'),
    sexo: texto('sexo'),
    estado_civil: texto('estado_civil'),
    data_nascimento: texto('data_nascimento'),
    natural_de: texto('natural_de'),
    nome_pai: texto('nome_pai'),
    nome_mae: texto('nome_mae'),

    endereco: texto('endereco'),
    bairro: texto('bairro'),
    cidade: texto('cidade'),
    estado: texto('estado'),
    cep: formatarCep(texto('cep')),
    telefone_residencial: formatarTelefone(texto('telefone_residencial')),
    celular: formatarTelefone(texto('celular')),
    email: texto('email'),

    ocupacao_principal: texto('ocupacao_principal'),
    empresa: texto('empresa'),
    telefone_empresa: formatarTelefone(texto('telefone_empresa')),
    endereco_empresa: texto('endereco_empresa'),
    escolaridade: texto('escolaridade'),
    curso_formacao: texto('curso_formacao'),

    batismo_data: texto('batismo_data'),
    batismo_igreja: texto('batismo_igreja'),
    batismo_cidade: texto('batismo_cidade'),
    batismo_estado: texto('batismo_estado'),

    igreja_anterior_nome: texto('igreja_anterior_nome'),
    igreja_anterior_cidade: texto('igreja_anterior_cidade'),
    igreja_anterior_estado: texto('igreja_anterior_estado'),

    preferencia_esporte: texto('preferencia_esporte'),
    preferencia_comida: texto('preferencia_comida'),
    preferencia_leitura: texto('preferencia_leitura'),
    talentos: texto('talentos'),

    conjuge_nome: texto('conjuge_nome'),
    conjuge_escolaridade: texto('conjuge_escolaridade'),
    conjuge_profissao: texto('conjuge_profissao'),
    conjuge_religiao: texto('conjuge_religiao'),
    data_casamento: texto('data_casamento'),
    filhos: props.ficha.filhos,

    pertence_pg: paraBooleano(props.ficha.pertence_pg),
    pg_qual: texto('pg_qual'),
    motivo_escolha_ibpaz: texto('motivo_escolha_ibpaz'),

    foto: null as File | null,
    consentimento: false,
});

const { toastError } = useSwal();

const ETAPAS = [
    { id: 'identificacao', titulo: 'Identificação' },
    { id: 'contato', titulo: 'Contato e endereço' },
    { id: 'familia', titulo: 'Família' },
    { id: 'vida-na-igreja', titulo: 'Vida na igreja' },
    { id: 'foto', titulo: 'Foto' },
    { id: 'confirmacao', titulo: 'Confirmação' },
] as const;

/** Mesma ordem de `ETAPAS` — usada só para achar a etapa de um erro do servidor. */
const CAMPOS_POR_ETAPA: string[][] = [
    [
        'nome',
        'sexo',
        'estado_civil',
        'data_nascimento',
        'natural_de',
        'nome_pai',
        'nome_mae',
    ],
    [
        'celular',
        'telefone_residencial',
        'email',
        'endereco',
        'bairro',
        'cidade',
        'estado',
        'cep',
        'ocupacao_principal',
        'empresa',
        'telefone_empresa',
        'endereco_empresa',
        'escolaridade',
        'curso_formacao',
    ],
    [
        'conjuge_nome',
        'conjuge_escolaridade',
        'conjuge_profissao',
        'conjuge_religiao',
        'data_casamento',
        'filhos',
    ],
    [
        'congregacao_id',
        'batismo_data',
        'batismo_igreja',
        'batismo_cidade',
        'batismo_estado',
        'igreja_anterior_nome',
        'igreja_anterior_cidade',
        'igreja_anterior_estado',
        'pertence_pg',
        'pg_qual',
        'preferencia_esporte',
        'preferencia_comida',
        'preferencia_leitura',
        'talentos',
        'motivo_escolha_ibpaz',
    ],
    ['foto'],
    ['consentimento'],
];

const etapa = ref(0);
const ultima = computed(() => etapa.value === ETAPAS.length - 1);
const ehCasado = computed(() => form.estado_civil === 'casado');

function irParaTopo(): void {
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

/**
 * Só a etapa 0 tem checagem antes de avançar: `nome` e `data_nascimento` são
 * os dois campos obrigatórios que aparecem nela, e travar aqui evita a
 * pessoa preencher as cinco etapas seguintes para só então descobrir, na
 * volta do servidor, que faltou a data de nascimento — o mesmo desconforto
 * que a ficha em papel de ninguém tem, porque o campo obrigatório fica logo
 * na primeira folha.
 */
function identificacaoValida(): boolean {
    form.clearErrors('nome', 'data_nascimento');

    let valido = true;

    if (!form.nome.trim()) {
        form.setError('nome', 'Informe seu nome completo.');
        valido = false;
    }

    if (!form.data_nascimento) {
        form.setError('data_nascimento', 'Informe a data de nascimento.');
        valido = false;
    }

    return valido;
}

function avancar(): void {
    if (etapa.value === 0 && !identificacaoValida()) {
        return;
    }

    if (etapa.value < ETAPAS.length - 1) {
        etapa.value++;
    }

    irParaTopo();
}

function voltar(): void {
    if (etapa.value > 0) {
        etapa.value--;
    }

    irParaTopo();
}

function adicionarFilho(): void {
    form.filhos.push({ nome: '', data_nascimento: null });
}

function removerFilho(indice: number): void {
    form.filhos.splice(indice, 1);
}

const previewFoto = ref<string | null>(null);

function selecionarFoto(evento: Event): void {
    const arquivo = (evento.target as HTMLInputElement).files?.[0] ?? null;

    if (previewFoto.value) {
        URL.revokeObjectURL(previewFoto.value);
    }

    form.foto = arquivo;
    previewFoto.value = arquivo ? URL.createObjectURL(arquivo) : null;
}

function removerFoto(): void {
    if (previewFoto.value) {
        URL.revokeObjectURL(previewFoto.value);
    }

    form.foto = null;
    previewFoto.value = null;
}

/**
 * Uma foto escolhida e depois enviada (sem passar por `removerFoto`) nunca
 * revoga a própria URL — sem isto o blob vazaria pela vida inteira da aba.
 */
onBeforeUnmount(() => {
    if (previewFoto.value) {
        URL.revokeObjectURL(previewFoto.value);
    }
});

/** Pula para a primeira etapa que contém um campo com erro vindo do servidor. */
function irParaEtapaComErro(): void {
    const camposComErro = Object.keys(form.errors);

    const indice = CAMPOS_POR_ETAPA.findIndex((campos) =>
        camposComErro.some((campo) =>
            campos.some((c) => campo === c || campo.startsWith(`${c}.`)),
        ),
    );

    if (indice !== -1) {
        etapa.value = indice;
    }

    irParaTopo();
}

function enviar(): void {
    // `forceFormData` porque a ficha pode carregar um arquivo (a foto).
    form.post(preCadastro.enviar.url(), {
        forceFormData: true,
        onError: () => {
            irParaEtapaComErro();
            toastError('Confira os campos destacados antes de enviar.');
        },
    });
}
</script>

<template>
    <Head title="Ficha de pré-cadastro" />

    <div class="mb-8">
        <p class="adm-eyebrow">Igreja Batista da Paz</p>
        <h1 class="adm-title">Ficha de pré-cadastro</h1>
        <p class="mt-2 text-sm text-muted-foreground">
            Etapa {{ etapa + 1 }} de {{ ETAPAS.length }} —
            {{ ETAPAS[etapa].titulo }}
        </p>
        <div class="mt-4 flex gap-1.5">
            <span
                v-for="(passo, indice) in ETAPAS"
                :key="passo.id"
                class="h-1.5 flex-1 rounded-full transition-colors"
                :class="indice <= etapa ? 'bg-primary' : 'bg-secondary'"
            />
        </div>
    </div>

    <p
        v-if="!identificado"
        class="mb-6 flex items-start gap-2.5 rounded-xl border border-border bg-secondary/60 p-4 text-sm text-muted-foreground"
    >
        <Info class="mt-0.5 size-4 shrink-0" />
        <span>
            Já é membro e seus dados não apareceram? Confira se o CPF e a data
            de nascimento digitados na tela anterior estão certos e
            <Link
                :href="preCadastro.inicio.url()"
                class="font-medium text-foreground underline"
            >
                tente de novo</Link
            >.
        </span>
    </p>

    <AlertError
        v-if="Object.keys(form.errors).length > 0"
        class="mb-6"
        title="Confira os campos destacados"
        :errors="Object.values(form.errors)"
    />

    <form
        class="flex flex-col gap-6"
        @submit.prevent="ultima ? enviar() : avancar()"
    >
        <SecaoFicha
            v-show="etapa === 0"
            id="identificacao"
            titulo="Identificação"
            descricao="Nome e data de nascimento são obrigatórios; o resto ajuda a igreja a te conhecer melhor."
            :icone="UserRound"
        >
            <div class="grid gap-4 sm:grid-cols-6">
                <div class="sm:col-span-4">
                    <CampoTexto
                        v-model="form.nome"
                        label="Nome completo *"
                        autocomplete="name"
                        :error="form.errors.nome"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        :model-value="formatarCpf(ficha.cpf)"
                        label="CPF"
                        desabilitado
                        dica="O mesmo CPF que você usou para entrar — não dá para trocar aqui."
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="form.sexo"
                        label="Sexo"
                        :opcoes="opcoes.sexos"
                        rotulo-vazio="Prefiro não informar"
                        :error="form.errors.sexo"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="form.estado_civil"
                        label="Estado civil"
                        :opcoes="opcoes.estados_civis"
                        rotulo-vazio="Selecione"
                        :error="form.errors.estado_civil"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoData
                        v-model="form.data_nascimento"
                        label="Data de nascimento *"
                        :error="form.errors.data_nascimento"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.natural_de"
                        label="Natural de"
                        placeholder="Cidade / UF"
                        :error="form.errors.natural_de"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.nome_pai"
                        label="Nome do pai"
                        :error="form.errors.nome_pai"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.nome_mae"
                        label="Nome da mãe"
                        :error="form.errors.nome_mae"
                    />
                </div>
            </div>
        </SecaoFicha>

        <SecaoFicha
            v-show="etapa === 1"
            id="contato"
            titulo="Contato e endereço"
            descricao="Assim a secretaria consegue falar com você quando precisar."
            :icone="MapPin"
        >
            <div class="grid gap-4 sm:grid-cols-6">
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.celular"
                        label="Celular"
                        placeholder="(65) 99999-8888"
                        :mascara="MASCARA_TELEFONE"
                        :error="form.errors.celular"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.telefone_residencial"
                        label="Telefone residencial"
                        placeholder="(65) 3333-4444"
                        :mascara="MASCARA_TELEFONE"
                        :error="form.errors.telefone_residencial"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.email"
                        label="E-mail"
                        type="email"
                        autocomplete="email"
                        :error="form.errors.email"
                    />
                </div>

                <div class="sm:col-span-6">
                    <CampoTexto
                        v-model="form.endereco"
                        label="Endereço"
                        :error="form.errors.endereco"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.bairro"
                        label="Bairro"
                        :error="form.errors.bairro"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.cidade"
                        label="Cidade"
                        :error="form.errors.cidade"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="form.estado"
                        label="UF"
                        :opcoes="opcoesUf"
                        rotulo-vazio="Selecione"
                        :error="form.errors.estado"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.cep"
                        label="CEP"
                        placeholder="78000-000"
                        :mascara="MASCARA_CEP"
                        :error="form.errors.cep"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.ocupacao_principal"
                        label="Ocupação"
                        :error="form.errors.ocupacao_principal"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.empresa"
                        label="Empresa"
                        :error="form.errors.empresa"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.telefone_empresa"
                        label="Telefone da empresa"
                        placeholder="(65) 3333-4444"
                        :mascara="MASCARA_TELEFONE"
                        :error="form.errors.telefone_empresa"
                    />
                </div>
                <div class="sm:col-span-4">
                    <CampoTexto
                        v-model="form.endereco_empresa"
                        label="Endereço da empresa"
                        :error="form.errors.endereco_empresa"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="form.escolaridade"
                        label="Escolaridade"
                        :opcoes="opcoes.escolaridades"
                        rotulo-vazio="Selecione"
                        :error="form.errors.escolaridade"
                    />
                </div>
                <div class="sm:col-span-4">
                    <CampoTexto
                        v-model="form.curso_formacao"
                        label="Curso de formação"
                        :error="form.errors.curso_formacao"
                    />
                </div>
            </div>
        </SecaoFicha>

        <SecaoFicha
            v-show="etapa === 2"
            id="familia"
            titulo="Família"
            descricao="Os dados do cônjuge só aparecem para quem está casado(a)."
            :icone="HeartHandshake"
        >
            <div v-if="ehCasado" class="grid gap-4 sm:grid-cols-6">
                <div class="sm:col-span-3">
                    <CampoTexto
                        v-model="form.conjuge_nome"
                        label="Nome do cônjuge"
                        :error="form.errors.conjuge_nome"
                    />
                </div>
                <div class="sm:col-span-3">
                    <CampoTexto
                        v-model="form.conjuge_profissao"
                        label="Profissão do cônjuge"
                        :error="form.errors.conjuge_profissao"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="form.conjuge_escolaridade"
                        label="Escolaridade do cônjuge"
                        :opcoes="opcoes.escolaridades"
                        rotulo-vazio="Selecione"
                        :error="form.errors.conjuge_escolaridade"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.conjuge_religiao"
                        label="Religião do cônjuge"
                        :error="form.errors.conjuge_religiao"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoData
                        v-model="form.data_casamento"
                        label="Data do casamento"
                        :error="form.errors.data_casamento"
                    />
                </div>
            </div>

            <p
                v-else
                class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                Os campos de cônjuge aparecem quando o estado civil (etapa
                anterior) for
                <strong class="text-foreground">Casado(a)</strong>.
            </p>

            <div class="mt-6">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <Baby class="size-4 text-muted-foreground" />
                        <span class="field-label">Filhos</span>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                        @click="adicionarFilho"
                    >
                        <Plus class="size-3.5" />
                        Adicionar filho
                    </button>
                </div>

                <div
                    v-if="form.filhos.length === 0"
                    class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
                >
                    Nenhum filho cadastrado.
                </div>

                <div v-else class="flex flex-col gap-3">
                    <div
                        v-for="(filho, indice) in form.filhos"
                        :key="indice"
                        class="grid items-end gap-3 sm:grid-cols-[1fr_200px_auto]"
                    >
                        <CampoTexto
                            v-model="filho.nome"
                            label="Nome"
                            :error="form.errors[`filhos.${indice}.nome`]"
                        />
                        <CampoData
                            v-model="filho.data_nascimento"
                            label="Nascimento"
                            :error="
                                form.errors[`filhos.${indice}.data_nascimento`]
                            "
                        />
                        <button
                            type="button"
                            title="Remover filho"
                            class="mb-0.5 grid size-[38px] place-items-center rounded-[10px] border border-border text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                            @click="removerFilho(indice)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </div>
                </div>
            </div>
        </SecaoFicha>

        <SecaoFicha
            v-show="etapa === 3"
            id="vida-na-igreja"
            titulo="Vida na igreja"
            descricao="Escolha sua congregação — o resto é para a igreja te conhecer melhor, nada aqui é obrigatório."
            :icone="Church"
        >
            <div class="grid gap-4 sm:grid-cols-6">
                <div class="sm:col-span-6">
                    <label class="field-label"
                        >Congregação que você frequenta *</label
                    >
                    <div class="mt-1">
                        <SearchableSelect
                            v-model="form.congregacao_id"
                            :options="congregacoes"
                            placeholder="Selecione a congregação..."
                        />
                    </div>
                    <InputError :message="form.errors.congregacao_id" />
                </div>

                <div class="sm:col-span-2">
                    <CampoData
                        v-model="form.batismo_data"
                        label="Data do batismo"
                        :error="form.errors.batismo_data"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.batismo_igreja"
                        label="Igreja onde foi batizado"
                        :error="form.errors.batismo_igreja"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.batismo_cidade"
                        label="Cidade do batismo"
                        :error="form.errors.batismo_cidade"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="form.batismo_estado"
                        label="UF do batismo"
                        :opcoes="opcoesUf"
                        rotulo-vazio="Selecione"
                        :error="form.errors.batismo_estado"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.igreja_anterior_nome"
                        label="Igreja anterior"
                        :error="form.errors.igreja_anterior_nome"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.igreja_anterior_cidade"
                        label="Cidade da igreja anterior"
                        :error="form.errors.igreja_anterior_cidade"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoSelect
                        v-model="form.igreja_anterior_estado"
                        label="UF da igreja anterior"
                        :opcoes="opcoesUf"
                        rotulo-vazio="Selecione"
                        :error="form.errors.igreja_anterior_estado"
                    />
                </div>

                <div class="flex items-center sm:col-span-2">
                    <CheckboxField
                        v-model="form.pertence_pg"
                        label="Participo de um PG (Pequeno Grupo)"
                    />
                </div>
                <div v-show="form.pertence_pg" class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.pg_qual"
                        label="Qual PG"
                        :error="form.errors.pg_qual"
                    />
                </div>

                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.preferencia_esporte"
                        label="Esporte preferido"
                        :error="form.errors.preferencia_esporte"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.preferencia_comida"
                        label="Comida preferida"
                        :error="form.errors.preferencia_comida"
                    />
                </div>
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.preferencia_leitura"
                        label="Leitura preferida"
                        :error="form.errors.preferencia_leitura"
                    />
                </div>

                <div class="sm:col-span-6">
                    <CampoArea
                        v-model="form.talentos"
                        label="Dons e talentos"
                        placeholder="Canto, instrumento, ensino, cozinha, artesanato..."
                        :error="form.errors.talentos"
                    />
                </div>
                <div class="sm:col-span-6">
                    <CampoArea
                        v-model="form.motivo_escolha_ibpaz"
                        label="Por que você escolheu a Igreja Batista da Paz"
                        :error="form.errors.motivo_escolha_ibpaz"
                    />
                </div>
            </div>
        </SecaoFicha>

        <SecaoFicha
            v-show="etapa === 4"
            id="foto"
            titulo="Foto"
            descricao="Ajuda a recepção e a equipe de crianças a te reconhecerem. Enviar é opcional."
            :icone="Camera"
        >
            <div
                class="flex flex-col items-center gap-4 sm:flex-row sm:items-start"
            >
                <AvatarPessoa
                    :nome="form.nome || '?'"
                    :url="previewFoto"
                    :tamanho="96"
                />

                <div class="flex flex-col gap-2">
                    <input
                        id="foto"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="max-w-[220px] text-[11px] text-muted-foreground file:mr-2 file:rounded-md file:border-0 file:bg-secondary file:px-2 file:py-1 file:text-[11px] file:font-medium file:text-foreground"
                        @change="selecionarFoto"
                    />
                    <button
                        v-if="previewFoto"
                        type="button"
                        class="self-start text-[11.5px] font-medium text-destructive"
                        @click="removerFoto"
                    >
                        Remover foto
                    </button>
                    <InputError :message="form.errors.foto" />
                    <p class="max-w-sm text-xs text-muted-foreground">
                        JPG, PNG ou WEBP, até 4 MB. A imagem é reprocessada pelo
                        nosso sistema — dados embutidos no arquivo, como
                        localização, não são guardados.
                    </p>
                </div>
            </div>
        </SecaoFicha>

        <SecaoFicha
            v-show="etapa === 5"
            id="confirmacao"
            titulo="Confirmação"
            :icone="ClipboardCheck"
        >
            <div class="flex flex-col gap-4">
                <p class="text-sm text-muted-foreground">
                    Ao enviar, sua ficha vai para a secretaria da igreja, que
                    confere os dados antes de incluí-la no cadastro de membros.
                    Você não precisa fazer mais nada.
                </p>

                <CheckboxField
                    v-model="form.consentimento"
                    label="Concordo com o uso dos meus dados"
                    description="Os dados desta ficha são usados apenas para o cadastro de membros da Igreja Batista da Paz e para a comunicação da igreja com você. A qualquer momento você pode pedir correção ou exclusão à secretaria."
                    :error="form.errors.consentimento"
                />
            </div>
        </SecaoFicha>

        <div class="flex items-center justify-between gap-3">
            <button
                v-if="etapa > 0"
                type="button"
                class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="voltar"
            >
                <ChevronLeft class="size-4" />
                Voltar
            </button>
            <span v-else />

            <button
                type="submit"
                class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                :disabled="form.processing"
            >
                <template v-if="ultima">
                    <Send class="size-4" />
                    Enviar ficha
                </template>
                <template v-else>
                    Continuar
                    <ChevronRight class="size-4" />
                </template>
            </button>
        </div>
    </form>
</template>
