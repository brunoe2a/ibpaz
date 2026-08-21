<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ImageOff } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import {
    formatarCep,
    formatarCpf,
    formatarData,
    formatarTelefone,
} from '@/lib/mascaras';
import * as membrosRoutes from '@/routes/membros';
import * as preCadastros from '@/routes/pre-cadastros';

interface LinhaComparativo {
    campo: string;
    rotulo: string;
    atual: string | null;
    proposto: string | null;
}

const props = defineProps<{
    proposta: Record<string, unknown> & {
        id: number;
        nome: string;
        cpf: string | null;
        status: string;
        status_rotulo: string;
        status_tom: string;
        origem_rotulo: string;
        origem_referencia: string | null;
        congregacao_nome: string | null;
        eh_atualizacao: boolean;
        membro_id: number | null;
        membro_nome: string | null;
        tem_foto: boolean;
        motivo_recusa: string | null;
        revisado_por: string | null;
        revisado_em: string | null;
        criado_em: string | null;
        filhos: Array<{ nome: string; data_nascimento: string | null }>;
    };
    comparativo: LinhaComparativo[];
    opcoes: {
        sexos: Array<{ value: string; label: string }>;
        estados_civis: Array<{ value: string; label: string }>;
        escolaridades: Array<{ value: string; label: string }>;
        cargos: Array<{ value: string; label: string }>;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pré-cadastros', href: '/pre-cadastros' },
            { title: 'Detalhe', href: '/pre-cadastros' },
        ],
    },
});

const { confirmAction } = useSwal();

const pendente = computed(() => props.proposta.status === 'pendente');
// `aprovar()` continua so para `pendente` (backend em
// `PreCadastroController::garantirPodeAprovar()`): aprovar uma proposta em
// quarentena promoveria uma segunda ficha para o mesmo CPF da proposta
// pendente que causou a quarentena. `recusar()` aceita os dois
// (`garantirPodeRecusar()`) — e o jeito de a secretaria tirar a duplicata
// do limbo depois de comparar as duas.
const podeRecusar = computed(
    () =>
        props.proposta.status === 'pendente' ||
        props.proposta.status === 'quarentena',
);
const modalRecusa = ref(false);
/** A foto e servida por download() (Task 13) — qualquer falha no meio do
 * caminho (arquivo removido, sessao expirada) chega aqui como erro de
 * carregamento da tag <img>, nunca como uma tela quebrada em silencio. */
const fotoComErro = ref(false);

/**
 * A planilha antiga não trazia sexo. Se a proposta chegou sem, o revisor pode
 * completar aqui na hora de aprovar — mas não é obrigado: o campo é opcional
 * na ficha desde a migration de 2026-08-20.
 */
const aprovacao = useForm({
    sexo: (props.proposta.sexo as string | null) ?? '',
});
const recusa = useForm({ motivo_recusa: '' });

/**
 * `PreCadastroController::aprovar()` devolve o erro em `cpf` (conflito) ou
 * `aprovacao` (qualquer outra falha do service) — nenhum dos dois é campo
 * deste formulário, que só ajusta `sexo`. Em runtime o Inertia preenche
 * `form.errors` com a bag inteira que veio do servidor, então o valor chega
 * certo; o cast só contorna o TS, que restringe `errors` às chaves de
 * `aprovacao` (ver `FormDataErrors` do pacote).
 */
const errosGerais = computed(() => {
    const erros = aprovacao.errors as Record<string, string | undefined>;

    return [erros.cpf, erros.aprovacao].filter(
        (mensagem): mensagem is string => !!mensagem,
    );
});

/**
 * Finding 5 da revisao final: a spec (linhas 150 e 362-364) promete que a
 * tela "oferece vincular em vez de duplicar" quando a aprovacao esbarra num
 * CPF ja cadastrado. `PreCadastroController::aprovar()` flasha os dados da
 * ficha existente (`membroExistenteId`/`membroExistenteNome` de
 * `ConflitoDeCpf`) junto do erro — isto le e guarda pra renderizar o link.
 */
const conflitoCpf = ref<{ membro_id: number; membro_nome: string } | null>(
    null,
);

let pararDeOuvirFlash: (() => void) | undefined;

onMounted(() => {
    pararDeOuvirFlash = router.on('flash', (evento) => {
        const flash = (evento as CustomEvent).detail?.flash;

        conflitoCpf.value =
            (flash?.conflitoCpf as typeof conflitoCpf.value) ?? null;
    });
});

onUnmounted(() => pararDeOuvirFlash?.());

/**
 * Campos da ficha física, na mesma lista e ordem que
 * `PreCadastro::camposDaProposta()` manda para `paraTela()`. Serve para duas
 * coisas: montar a "ficha inteira" quando a proposta é nova, e traduzir o
 * `campo` / formatar `atual`/`proposto` que o comparativo já manda prontos
 * (datas em `Y-m-d`, telefone e CEP só com dígitos, booleano como '1'/'0').
 */
type FormatoDeCampo =
    | 'cpf'
    | 'telefone'
    | 'cep'
    | 'data'
    | 'booleano'
    | 'sexo'
    | 'estado_civil'
    | 'escolaridade'
    | 'cargo';

const CAMPOS: Array<{
    campo: string;
    rotulo: string;
    formato?: FormatoDeCampo;
}> = [
    { campo: 'nome', rotulo: 'Nome' },
    { campo: 'cpf', rotulo: 'CPF', formato: 'cpf' },
    { campo: 'sexo', rotulo: 'Sexo', formato: 'sexo' },
    { campo: 'estado_civil', rotulo: 'Estado civil', formato: 'estado_civil' },
    { campo: 'data_nascimento', rotulo: 'Nascimento', formato: 'data' },
    { campo: 'natural_de', rotulo: 'Natural de' },
    { campo: 'nome_pai', rotulo: 'Nome do pai' },
    { campo: 'nome_mae', rotulo: 'Nome da mãe' },
    { campo: 'endereco', rotulo: 'Endereço' },
    { campo: 'bairro', rotulo: 'Bairro' },
    { campo: 'cidade', rotulo: 'Cidade' },
    { campo: 'estado', rotulo: 'UF' },
    { campo: 'cep', rotulo: 'CEP', formato: 'cep' },
    {
        campo: 'telefone_residencial',
        rotulo: 'Telefone residencial',
        formato: 'telefone',
    },
    { campo: 'celular', rotulo: 'Celular', formato: 'telefone' },
    { campo: 'email', rotulo: 'E-mail' },
    { campo: 'ocupacao_principal', rotulo: 'Ocupação principal' },
    { campo: 'empresa', rotulo: 'Empresa' },
    {
        campo: 'telefone_empresa',
        rotulo: 'Telefone da empresa',
        formato: 'telefone',
    },
    { campo: 'endereco_empresa', rotulo: 'Endereço da empresa' },
    { campo: 'escolaridade', rotulo: 'Escolaridade', formato: 'escolaridade' },
    { campo: 'curso_formacao', rotulo: 'Curso de formação' },
    { campo: 'cargo', rotulo: 'Cargo', formato: 'cargo' },
    { campo: 'batismo_data', rotulo: 'Data do batismo', formato: 'data' },
    { campo: 'batismo_igreja', rotulo: 'Igreja onde foi batizado' },
    { campo: 'batismo_cidade', rotulo: 'Cidade do batismo' },
    { campo: 'batismo_estado', rotulo: 'UF do batismo' },
    { campo: 'igreja_anterior_nome', rotulo: 'Igreja anterior' },
    { campo: 'igreja_anterior_cidade', rotulo: 'Cidade anterior' },
    { campo: 'igreja_anterior_estado', rotulo: 'UF anterior' },
    { campo: 'conjuge_nome', rotulo: 'Cônjuge' },
    {
        campo: 'conjuge_escolaridade',
        rotulo: 'Escolaridade do cônjuge',
        // Mesma lista de opções de `escolaridade` — é o mesmo enum.
        formato: 'escolaridade',
    },
    { campo: 'conjuge_profissao', rotulo: 'Profissão do cônjuge' },
    { campo: 'conjuge_religiao', rotulo: 'Religião do cônjuge' },
    { campo: 'data_casamento', rotulo: 'Casamento', formato: 'data' },
    { campo: 'pertence_pg', rotulo: 'Pertence a um PG', formato: 'booleano' },
    { campo: 'pg_qual', rotulo: 'Qual PG' },
    { campo: 'motivo_escolha_ibpaz', rotulo: 'Por que a IBPaz' },
    { campo: 'talentos', rotulo: 'Talentos' },
    { campo: 'preferencia_esporte', rotulo: 'Esporte preferido' },
    { campo: 'preferencia_comida', rotulo: 'Comida preferida' },
    { campo: 'preferencia_leitura', rotulo: 'Leitura preferida' },
];

// Derivados de CAMPOS: traduzem o `campo` do comparativo (que o backend só
// manda como `str_replace('_', ' ', $campo)`) e escolhem a máscara certa —
// tanto pra ficha nova quanto pra cada linha do comparativo.
const rotuloPorCampo: Record<string, string> = {};
const formatoPorCampo: Record<string, string | undefined> = {};

for (const item of CAMPOS) {
    rotuloPorCampo[item.campo] = item.rotulo;
    formatoPorCampo[item.campo] = item.formato;
}

function paraMapaDeRotulos(
    opcoes: Array<{ value: string; label: string }>,
): Record<string, string> {
    const mapa: Record<string, string> = {};

    for (const opcao of opcoes) {
        mapa[opcao.value] = opcao.label;
    }

    return mapa;
}

/**
 * Um mapa `valor salvo -> rótulo` por enum, construído a partir das listas
 * que `PreCadastroController::show()` manda em `opcoes`. É esta tela que
 * decide se uma proposta vira ficha — mostrar o backing value do enum
 * (`diacono`, `1grau`, `casado`) em vez do rótulo (`Diácono`, `1º Grau`,
 * `Casado(a)`) atrapalha justamente a decisão que a tela existe para apoiar.
 * `conjuge_escolaridade` usa o mesmo mapa de `escolaridade` — é o mesmo enum.
 */
const mapasDeOpcoes = computed<Record<string, Record<string, string>>>(() => ({
    sexo: paraMapaDeRotulos(props.opcoes.sexos),
    estado_civil: paraMapaDeRotulos(props.opcoes.estados_civis),
    escolaridade: paraMapaDeRotulos(props.opcoes.escolaridades),
    cargo: paraMapaDeRotulos(props.opcoes.cargos),
}));

function formatar(valor: unknown, formato?: string): string {
    const texto = valor === null || valor === undefined ? '' : String(valor);

    if (texto === '') {
        return '—';
    }

    switch (formato) {
        case 'cpf':
            return formatarCpf(texto);
        case 'telefone':
            return formatarTelefone(texto);
        case 'cep':
            return formatarCep(texto);
        case 'data':
            return formatarData(texto);
        case 'booleano':
            return texto === '1' ? 'Sim' : 'Não';
        case 'sexo':
        case 'estado_civil':
        case 'escolaridade':
        case 'cargo':
            return mapasDeOpcoes.value[formato]?.[texto] ?? texto;
        default:
            return texto;
    }
}

const preenchidos = computed(() =>
    CAMPOS.filter(({ campo }) => {
        const valor = props.proposta[campo];

        return valor !== null && valor !== undefined && valor !== '';
    }),
);

async function aprovar(): Promise<void> {
    const confirmado = await confirmAction(
        props.proposta.eh_atualizacao
            ? 'Aplicar a atualização?'
            : 'Aprovar e cadastrar?',
        props.proposta.eh_atualizacao
            ? `Os dados abaixo substituem os da ficha de ${props.proposta.membro_nome}.`
            : 'A pessoa passa a constar como membro ativo.',
        'Aprovar',
    );

    if (!confirmado) {
        return;
    }

    // Sem isto, um segundo clique que resolve o conflito (ex.: revisor
    // corrigiu o CPF e reenviou) deixaria o link da tentativa anterior
    // preso na tela ate um novo flash chegar.
    conflitoCpf.value = null;
    aprovacao.post(preCadastros.aprovar.url(props.proposta.id));
}

function recusar(): void {
    recusa.post(preCadastros.recusar.url(props.proposta.id), {
        onSuccess: () => {
            modalRecusa.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`Pré-cadastro — ${proposta.nome}`" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero eyebrow="Pré-cadastro" :title="proposta.nome">
            <template #actions>
                <Link
                    :href="preCadastros.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar para a fila
                </Link>
            </template>
        </PageHero>

        <div class="adm-card p-4">
            <div class="flex flex-wrap items-center gap-3">
                <StatusTag :tone="proposta.status_tom">{{
                    proposta.status_rotulo
                }}</StatusTag>
                <span class="text-sm text-muted-foreground">
                    {{ proposta.origem_rotulo }}
                    <template v-if="proposta.origem_referencia">
                        ({{ proposta.origem_referencia }})
                    </template>
                    · {{ proposta.congregacao_nome ?? 'Sem congregação' }} ·
                    recebida em {{ proposta.criado_em }}
                </span>
            </div>

            <p v-if="proposta.motivo_recusa" class="mt-3 text-sm">
                <strong>Motivo da recusa:</strong> {{ proposta.motivo_recusa }}
            </p>
            <p
                v-if="proposta.revisado_por"
                class="mt-1 text-xs text-muted-foreground"
            >
                Revisado por {{ proposta.revisado_por }} em
                {{ proposta.revisado_em }}
            </p>
        </div>

        <!-- Atualização: só o que mudou, lado a lado. -->
        <div v-if="proposta.eh_atualizacao" class="adm-card">
            <div class="p-4">
                <h2 class="adm-title">
                    O que muda na ficha de {{ proposta.membro_nome }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    Campos não listados continuam como estão — a proposta não
                    apaga o que veio em branco.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Campo</th>
                            <th>Hoje</th>
                            <th>Proposto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="comparativo.length === 0">
                            <td
                                colspan="3"
                                class="py-8 text-center text-muted-foreground"
                            >
                                Nada mudou — a pessoa reenviou os mesmos dados.
                            </td>
                        </tr>
                        <tr v-for="linha in comparativo" :key="linha.campo">
                            <td>
                                {{
                                    rotuloPorCampo[linha.campo] ?? linha.rotulo
                                }}
                            </td>
                            <td class="text-muted-foreground line-through">
                                {{
                                    formatar(
                                        linha.atual,
                                        formatoPorCampo[linha.campo],
                                    )
                                }}
                            </td>
                            <td class="font-medium">
                                {{
                                    formatar(
                                        linha.proposto,
                                        formatoPorCampo[linha.campo],
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Ficha nova: tudo é novidade. -->
        <div v-else class="adm-card p-4 sm:p-6">
            <h2 class="adm-title mb-4">Ficha proposta</h2>

            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="item in preenchidos" :key="item.campo">
                    <dt class="field-label">{{ item.rotulo }}</dt>
                    <dd class="text-sm">
                        {{ formatar(proposta[item.campo], item.formato) }}
                    </dd>
                </div>
            </dl>

            <div v-if="proposta.filhos.length > 0" class="mt-6">
                <h3 class="field-label mb-2">Filhos</h3>
                <ul class="flex flex-col gap-1.5">
                    <li
                        v-for="(filho, i) in proposta.filhos"
                        :key="i"
                        class="flex items-center justify-between gap-3 rounded-lg bg-secondary px-3 py-2 text-[13px]"
                    >
                        <span>{{ filho.nome }}</span>
                        <span
                            v-if="filho.data_nascimento"
                            class="text-muted-foreground"
                        >
                            {{ formatarData(filho.data_nascimento) }}
                        </span>
                    </li>
                </ul>
            </div>

            <img
                v-if="proposta.tem_foto && !fotoComErro"
                :src="preCadastros.foto(proposta.id).url"
                alt="Foto enviada no pré-cadastro"
                class="mt-6 size-40 rounded-xl object-cover"
                @error="fotoComErro = true"
            />
            <div
                v-else-if="proposta.tem_foto"
                class="mt-6 flex size-40 flex-col items-center justify-center gap-1.5 rounded-xl bg-secondary text-muted-foreground"
            >
                <ImageOff class="size-6" />
                <span class="text-center text-[11px] leading-tight"
                    >Não foi possível carregar a foto</span
                >
            </div>
        </div>

        <div v-if="podeRecusar" class="adm-card p-4 sm:p-6">
            <h2 class="adm-title">Decisão</h2>

            <template v-if="pendente">
                <AlertError
                    v-if="errosGerais.length > 0"
                    class="mt-4"
                    title="Não foi possível aprovar"
                    :errors="errosGerais"
                />

                <!--
                    Finding 5 da revisao final: "oferece vincular em vez de
                    duplicar" (spec, linhas 150 e 362-364) — em vez de so
                    nomear o conflito no texto do erro acima, um link direto
                    pra ficha existente poupa a secretaria de caçar o `#id`
                    na listagem de membros.
                -->
                <p v-if="conflitoCpf" class="mt-3 text-sm">
                    <Link
                        :href="membrosRoutes.show.url(conflitoCpf.membro_id)"
                        class="font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Ver ficha de {{ conflitoCpf.membro_nome }}
                    </Link>
                </p>

                <div class="mt-4 max-w-sm">
                    <CampoSelect
                        v-model="aprovacao.sexo"
                        label="Sexo"
                        :opcoes="opcoes.sexos"
                        rotulo-vazio="Não informado"
                        dica="As fichas importadas do sistema antigo não trazem este campo. Preencher é opcional — dá para completar depois, na ficha do membro."
                        :error="aprovacao.errors.sexo"
                    />
                </div>
            </template>

            <!-- Em quarentena: so a recusa fica disponivel. Aprovar
            promoveria uma segunda ficha para o mesmo CPF da proposta
            pendente que causou esta quarentena — a secretaria precisa
            comparar as duas antes de decidir. -->
            <p v-else class="mt-4 text-sm text-muted-foreground">
                Esta ficha ficou em quarentena porque o CPF já tem uma proposta
                pendente. Compare as duas e recuse a que não deve seguir.
            </p>

            <div class="mt-6 flex flex-wrap gap-3">
                <button
                    v-if="pendente"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    :disabled="aprovacao.processing"
                    @click="aprovar"
                >
                    {{
                        proposta.eh_atualizacao
                            ? 'Aplicar atualização'
                            : 'Aprovar e cadastrar'
                    }}
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="modalRecusa = true"
                >
                    Recusar
                </button>
            </div>
        </div>
    </div>

    <Modal
        :open="modalRecusa"
        title="Recusar esta ficha"
        eyebrow="Fica registrado"
        @close="modalRecusa = false"
    >
        <CampoArea
            v-model="recusa.motivo_recusa"
            label="Motivo"
            placeholder="Ex.: ficha duplicada, já cadastrada em 2019."
            dica="O motivo fica registrado. Recusa sem explicação vira mistério daqui a seis meses."
            :linhas="4"
            :error="recusa.errors.motivo_recusa"
        />

        <template #footer>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalRecusa = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                class="rounded-[10px] bg-destructive px-5 py-2.5 text-sm font-semibold text-destructive-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                :disabled="recusa.processing"
                @click="recusar"
            >
                Recusar ficha
            </button>
        </template>
    </Modal>
</template>
