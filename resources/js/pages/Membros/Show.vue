<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Briefcase,
    Church,
    Droplets,
    FileText,
    HeartHandshake,
    History,
    Link2,
    Pencil,
    Repeat,
    ScanFace,
    Send,
    Sparkles,
    Trash2,
    UsersRound,
    UserRound,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { hojeIso } from '@/lib/datas';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import ItemDeAcao from '@/components/ItemDeAcao.vue';
import MenuDeAcoes from '@/components/MenuDeAcoes.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSenhaTemporaria } from '@/composables/useSenhaTemporaria';
import { useSwal } from '@/composables/useSwal';
import {
    enderecoResumido,
    formatarCep,
    formatarData,
    formatarTelefone,
} from '@/lib/mascaras';
import { UNIDADES_FEDERATIVAS } from '@/lib/mascaras';
import gabineteRoutes from '@/routes/gabinete';
import * as batismoRoutes from '@/routes/batismo';
import * as departamentosRoutes from '@/routes/departamentos';
import * as membrosRoutes from '@/routes/membros';
import * as transferenciasRoutes from '@/routes/transferencias';

type Ficha = Record<string, unknown> & {
    id: number;
    nome: string;
    foto_url: string | null;
    status: string;
    status_rotulo: string;
    status_tom: string;
    forma_entrada_rotulo: string;
    idade: number | null;
    congregacao_nome: string | null;
    filhos: {
        nome: string;
        data_nascimento: string | null;
        filho_membro_id: number | null;
    }[];
};

type CandidaturaAoBatismo = {
    id: number;
    turma_nome: string | null;
    status_rotulo: string;
    status_tom: string;
    batismo_data: string | null;
    batismo_local: string | null;
};

type TransferenciaDeSaida = {
    id: number;
    igreja_destino: string;
    cidade_destino: string | null;
    estado_destino: string | null;
    data: string;
};

type ParticipacaoEmDepartamento = {
    id: number;
    departamento_id: number;
    nome: string | null;
    funcao: string | null;
    data_entrada: string;
    data_saida: string | null;
    ativo: boolean;
};

type LinhaHistorico = {
    id: number;
    status_anterior: string | null;
    status_novo: string;
    status_tom: string;
    data: string;
    motivo: string | null;
    registrado_por: string | null;
};

const props = defineProps<{
    membro: Ficha;
    historico: LinhaHistorico[];
    departamentos: ParticipacaoEmDepartamento[];
    link_gabinete: boolean;
    pgs: {
        id: number;
        nome: string | null;
        entrada: string;
        saida: string | null;
    }[];
    ebd: {
        id: number;
        classe: string | null;
        periodo: string | null;
        status: string;
        percentual: number | null;
    }[];
    batismos: CandidaturaAoBatismo[];
    transferencias: TransferenciaDeSaida[];
    opcoes: { status: { value: string; label: string }[] };
    portal: { liberado: boolean; tem_email: boolean };
    reconhecimento: {
        autorizado: boolean;
        autorizado_em: string | null;
        adulto: boolean;
        preparado: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Membros', href: '/membros' },
            { title: 'Ficha', href: '/membros' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmDelete, confirmAction, toastError } = useSwal();

useSenhaTemporaria();

async function liberarPortal(): Promise<void> {
    const texto = props.portal.liberado
        ? 'Uma nova senha temporária substitui a atual, se esta pessoa entrar só pelo portal.'
        : 'Esta pessoa passa a entrar no sistema para ver o próprio portal.';

    if (await confirmAction('Liberar portal?', texto, 'Liberar')) {
        router.post(
            membrosRoutes.portal.url(props.membro.id),
            {},
            { preserveScroll: true },
        );
    }
}

async function alterarConsentimento(autorizado: boolean): Promise<void> {
    const texto = autorizado
        ? props.reconhecimento.adulto
            ? 'Confirme que a pessoa autorizou o uso da foto da ficha para reconhecimento nas fotos da galeria.'
            : 'Menor de idade ou sem data de nascimento: confirme que o responsável autorizou.'
        : 'O descritor do rosto e as marcações feitas pelo reconhecimento serão apagados.';

    if (
        await confirmAction(
            autorizado ? 'Registrar autorização?' : 'Revogar autorização?',
            texto,
            autorizado ? 'Registrar' : 'Revogar',
        )
    ) {
        router.post(
            membrosRoutes.reconhecimentoFacial.url(props.membro.id),
            { autorizado },
            { preserveScroll: true },
        );
    }
}

/** Lê um campo da ficha como texto, com traço para o que não foi preenchido. */
function texto(campo: string): string {
    const valor = props.membro[campo];

    return valor === null || valor === undefined || valor === ''
        ? '—'
        : String(valor);
}

const endereco = computed(() =>
    enderecoResumido({
        endereco: props.membro.endereco as string | null,
        bairro: props.membro.bairro as string | null,
    }),
);

// ---------------------------------------------------------- Mudar status
const modalStatus = ref(false);

// `data` é nome reservado no useForm do Inertia v3 — daí `data_mudanca`,
// que é também o nome que o AlterarStatusMembroRequest espera.
const formStatus = useForm({
    status: props.membro.status,
    data_mudanca: hojeIso(),
    motivo: '',
});

function abrirStatus(): void {
    formStatus.clearErrors();
    formStatus.status = props.membro.status;
    formStatus.data_mudanca = hojeIso();
    formStatus.motivo = '';
    modalStatus.value = true;
}

function salvarStatus(): void {
    formStatus.post(membrosRoutes.status.url(props.membro.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalStatus.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

// ------------------------------------------------- Transferir para outra igreja
const modalTransferencia = ref(false);

// `data` é reservado no useForm do Inertia v3 — daí `data_transferencia`.
const formTransferencia = useForm({
    igreja_destino: '',
    cidade_destino: '',
    estado_destino: '',
    data_transferencia: hojeIso(),
    observacoes: '',
});

function abrirTransferencia(): void {
    formTransferencia.reset();
    formTransferencia.clearErrors();
    formTransferencia.data_transferencia = hojeIso();
    modalTransferencia.value = true;
}

function salvarTransferencia(): void {
    formTransferencia.post(transferenciasRoutes.saida.url(props.membro.id), {
        preserveScroll: true,
        onSuccess: () => {
            modalTransferencia.value = false;
        },
        onError: () => toastError('Confira os campos destacados.'),
    });
}

function excluir(): void {
    void confirmDelete(
        `A ficha de ${props.membro.nome} sairá do cadastro de membros.`,
        membrosRoutes.destroy.url(props.membro.id),
    );
}
</script>

<template>
    <Head :title="membro.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="membro.nome"
            :description="`${membro.forma_entrada_rotulo} · ${membro.congregacao_nome ?? 'Sem congregação'}`"
            eyebrow="Ficha de membro"
        >
            <template #actions>
                <Link
                    :href="membrosRoutes.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
                <a
                    :href="membrosRoutes.ficha.url(membro.id)"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <FileText class="size-4" />
                    Imprimir ficha
                </a>
                <button
                    v-if="pode('membros.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="abrirStatus"
                >
                    <Repeat class="size-4" />
                    Mudar status
                </button>
                <button
                    v-if="
                        pode('transferencias.cadastrar') &&
                        membro.status !== 'transferido'
                    "
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="abrirTransferencia"
                >
                    <Send class="size-4" />
                    Transferir membro
                </button>
                <Link
                    v-if="pode('membros.editar')"
                    :href="membrosRoutes.edit.url(membro.id)"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                >
                    <Pencil class="size-4" />
                    Editar ficha
                </Link>
            </template>
        </PageHero>

        <div class="grid gap-5 xl:grid-cols-[320px_1fr]">
            <!-- Cartão de identificação -->
            <aside class="flex flex-col gap-5">
                <div class="adm-card flex flex-col items-center gap-3 p-6">
                    <AvatarPessoa
                        :nome="membro.nome"
                        :url="membro.foto_url"
                        :tamanho="120"
                    />
                    <h2 class="adm-title text-center text-lg">
                        {{ membro.nome }}
                    </h2>
                    <StatusTag :tone="membro.status_tom">
                        {{ membro.status_rotulo }}
                    </StatusTag>

                    <dl class="mt-2 w-full text-[13px]">
                        <div
                            class="flex justify-between gap-3 border-t border-[color:var(--border-soft)] py-2"
                        >
                            <dt class="text-muted-foreground">Idade</dt>
                            <dd>
                                {{
                                    membro.idade === null
                                        ? '—'
                                        : `${membro.idade} anos`
                                }}
                            </dd>
                        </div>
                        <div
                            class="flex justify-between gap-3 border-t border-[color:var(--border-soft)] py-2"
                        >
                            <dt class="text-muted-foreground">Celular</dt>
                            <dd>
                                {{
                                    formatarTelefone(
                                        membro.celular as string | null,
                                    ) || '—'
                                }}
                            </dd>
                        </div>
                        <div
                            class="flex justify-between gap-3 border-t border-[color:var(--border-soft)] py-2"
                        >
                            <dt class="text-muted-foreground">E-mail</dt>
                            <dd class="truncate">{{ texto('email') }}</dd>
                        </div>
                        <div
                            class="flex justify-between gap-3 border-t border-[color:var(--border-soft)] py-2"
                        >
                            <dt class="text-muted-foreground">Recebido em</dt>
                            <dd>
                                {{
                                    formatarData(
                                        membro.data_recebimento as
                                            string | null,
                                    ) || '—'
                                }}
                            </dd>
                        </div>
                    </dl>

                    <button
                        v-if="pode('membros.deletar')"
                        type="button"
                        class="mt-2 inline-flex items-center gap-1.5 text-[12.5px] font-medium text-destructive"
                        @click="excluir"
                    >
                        <Trash2 class="size-3.5" />
                        Remover do cadastro
                    </button>
                </div>

                <!-- Portal e reconhecimento facial -->
                <div
                    v-if="pode('membros.editar')"
                    class="adm-card flex flex-col gap-4 p-5"
                >
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center gap-2">
                            <UserRound class="size-4 text-muted-foreground" />
                            <h3 class="adm-title text-sm">Portal do membro</h3>
                        </div>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{
                                portal.liberado
                                    ? 'Acesso liberado.'
                                    : portal.tem_email
                                      ? 'Ainda sem acesso.'
                                      : 'Cadastre o e-mail na ficha para liberar.'
                            }}
                        </p>
                        <button
                            type="button"
                            :disabled="!portal.tem_email"
                            class="self-start rounded-[10px] border border-border px-3 py-2 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground disabled:cursor-not-allowed disabled:opacity-60"
                            @click="liberarPortal"
                        >
                            {{
                                portal.liberado
                                    ? 'Gerar nova senha'
                                    : 'Liberar portal'
                            }}
                        </button>
                    </div>

                    <div
                        class="flex flex-col gap-2 border-t border-[color:var(--border-soft)] pt-4"
                    >
                        <div class="flex items-center gap-2">
                            <ScanFace class="size-4 text-muted-foreground" />
                            <h3 class="adm-title text-sm">
                                Reconhecimento facial
                            </h3>
                        </div>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{
                                reconhecimento.autorizado
                                    ? `Autorizado em ${formatarData(reconhecimento.autorizado_em)}${reconhecimento.preparado ? '.' : ', rosto ainda não preparado.'}`
                                    : 'Sem autorização: esta pessoa fica de fora da comparação.'
                            }}
                        </p>
                        <button
                            type="button"
                            class="self-start rounded-[10px] border border-border px-3 py-2 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                            @click="
                                alterarConsentimento(!reconhecimento.autorizado)
                            "
                        >
                            {{
                                reconhecimento.autorizado
                                    ? 'Revogar autorização'
                                    : 'Registrar autorização'
                            }}
                        </button>
                    </div>
                </div>

                <!-- Histórico de status -->
                <div class="adm-card p-5">
                    <div class="mb-4 flex items-center gap-2">
                        <History class="size-4 text-muted-foreground" />
                        <h3 class="adm-title text-sm">Histórico de status</h3>
                    </div>

                    <p
                        v-if="historico.length === 0"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Nenhuma mudança registrada.
                    </p>

                    <ol v-else class="flex flex-col gap-3">
                        <li
                            v-for="linha in historico"
                            :key="linha.id"
                            class="border-l-2 border-[color:var(--border-soft)] pl-3"
                        >
                            <div class="flex items-center gap-2">
                                <StatusTag :tone="linha.status_tom">
                                    {{ linha.status_novo }}
                                </StatusTag>
                                <span
                                    class="font-mono text-[10.5px] text-muted-foreground"
                                >
                                    {{ formatarData(linha.data) }}
                                </span>
                            </div>
                            <p
                                v-if="linha.status_anterior"
                                class="mt-1 text-[12px] text-muted-foreground"
                            >
                                Antes: {{ linha.status_anterior }}
                            </p>
                            <p v-if="linha.motivo" class="mt-1 text-[12.5px]">
                                {{ linha.motivo }}
                            </p>
                            <p
                                v-if="linha.registrado_por"
                                class="mt-0.5 text-[11.5px] text-muted-foreground"
                            >
                                por {{ linha.registrado_por }}
                            </p>
                        </li>
                    </ol>
                </div>
            </aside>

            <!-- Ficha completa -->
            <div class="flex flex-col gap-5">
                <section class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex items-center gap-2">
                        <UserRound class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">Dados pessoais</h3>
                    </div>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="field-label">Sexo</dt>
                            <dd class="text-sm">
                                {{ membro.sexo_rotulo ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Estado civil</dt>
                            <dd class="text-sm">
                                {{ texto('estado_civil_rotulo') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Natural de</dt>
                            <dd class="text-sm">{{ texto('natural_de') }}</dd>
                        </div>
                        <div>
                            <dt class="field-label">Nascimento</dt>
                            <dd class="text-sm">
                                {{
                                    formatarData(
                                        membro.data_nascimento as string | null,
                                    ) || '—'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Nome do pai</dt>
                            <dd class="text-sm">{{ texto('nome_pai') }}</dd>
                        </div>
                        <div>
                            <dt class="field-label">Nome da mãe</dt>
                            <dd class="text-sm">{{ texto('nome_mae') }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="field-label">Endereço</dt>
                            <dd class="text-sm">{{ endereco || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="field-label">CEP</dt>
                            <dd class="text-sm">
                                {{
                                    formatarCep(membro.cep as string | null) ||
                                    '—'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Telefone residencial</dt>
                            <dd class="text-sm">
                                {{
                                    formatarTelefone(
                                        membro.telefone_residencial as
                                            string | null,
                                    ) || '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex items-center gap-2">
                        <Briefcase class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">Dados profissionais</h3>
                    </div>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="field-label">Ocupação</dt>
                            <dd class="text-sm">
                                {{ texto('ocupacao_principal') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Empresa</dt>
                            <dd class="text-sm">{{ texto('empresa') }}</dd>
                        </div>
                        <div>
                            <dt class="field-label">Curso de formação</dt>
                            <dd class="text-sm">
                                {{ texto('curso_formacao') }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex items-center gap-2">
                        <Droplets class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">Batismo</h3>
                    </div>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="field-label">Data</dt>
                            <dd class="text-sm">
                                {{
                                    formatarData(
                                        membro.batismo_data as string | null,
                                    ) || '—'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Igreja</dt>
                            <dd class="text-sm">
                                {{ texto('batismo_igreja') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Cidade / UF</dt>
                            <dd class="text-sm">
                                {{ texto('batismo_cidade') }} /
                                {{ texto('batismo_estado') }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section
                    v-if="membro.igreja_anterior_nome"
                    class="adm-card p-5 sm:p-6"
                >
                    <div class="mb-4 flex items-center gap-2">
                        <Church class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">Igreja anterior</h3>
                    </div>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="field-label">Nome</dt>
                            <dd class="text-sm">
                                {{ texto('igreja_anterior_nome') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Cidade</dt>
                            <dd class="text-sm">
                                {{ texto('igreja_anterior_cidade') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">UF</dt>
                            <dd class="text-sm">
                                {{ texto('igreja_anterior_estado') }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex items-center gap-2">
                        <HeartHandshake class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">Família</h3>
                    </div>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="field-label">Cônjuge</dt>
                            <dd class="text-sm">
                                <!-- Cônjuge que é membro vira link para a ficha dele. -->
                                <Link
                                    v-if="membro.conjuge_membro_id"
                                    :href="
                                        membrosRoutes.show.url(
                                            membro.conjuge_membro_id as number,
                                        )
                                    "
                                    class="inline-flex items-center gap-1 font-medium text-primary"
                                >
                                    <Link2 class="size-3.5" />
                                    {{ texto('conjuge_nome_exibicao') }}
                                </Link>
                                <span v-else>{{ texto('conjuge_nome') }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Profissão</dt>
                            <dd class="text-sm">
                                {{ texto('conjuge_profissao') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Casamento</dt>
                            <dd class="text-sm">
                                {{
                                    formatarData(
                                        membro.data_casamento as string | null,
                                    ) || '—'
                                }}
                            </dd>
                        </div>
                    </dl>

                    <div v-if="membro.filhos.length > 0" class="mt-4">
                        <p class="field-label mb-2">Filhos</p>
                        <ul class="flex flex-col gap-1.5">
                            <li
                                v-for="(filho, i) in membro.filhos"
                                :key="i"
                                class="flex items-center justify-between gap-3 rounded-lg bg-secondary px-3 py-2 text-[13px]"
                            >
                                <Link
                                    v-if="filho.filho_membro_id"
                                    :href="
                                        membrosRoutes.show.url(
                                            filho.filho_membro_id,
                                        )
                                    "
                                    class="font-medium text-primary hover:underline"
                                >
                                    {{ filho.nome }}
                                </Link>
                                <span v-else>{{ filho.nome }}</span>
                                <span class="text-muted-foreground">
                                    {{
                                        formatarData(filho.data_nascimento) ||
                                        '—'
                                    }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </section>

                <section class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex items-center gap-2">
                        <UsersRound class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">Departamentos</h3>
                    </div>

                    <p
                        v-if="departamentos.length === 0"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Este membro ainda não participa de nenhum departamento.
                    </p>

                    <ul v-else class="flex flex-col gap-2">
                        <li
                            v-for="participacao in departamentos"
                            :key="participacao.id"
                            class="flex items-center justify-between gap-3 rounded-[10px] border border-border px-3 py-2.5"
                        >
                            <div class="flex min-w-0 flex-col">
                                <Link
                                    :href="
                                        departamentosRoutes.show.url(
                                            participacao.departamento_id,
                                        )
                                    "
                                    class="truncate text-[13px] font-medium hover:text-primary"
                                >
                                    {{ participacao.nome }}
                                </Link>
                                <span
                                    class="text-[11.5px] text-muted-foreground"
                                >
                                    {{
                                        participacao.funcao ??
                                        'Sem função definida'
                                    }}
                                    · desde
                                    {{
                                        formatarData(participacao.data_entrada)
                                    }}
                                    <template v-if="participacao.data_saida">
                                        até
                                        {{
                                            formatarData(
                                                participacao.data_saida,
                                            )
                                        }}
                                    </template>
                                </span>
                            </div>
                            <StatusTag
                                :tone="
                                    participacao.ativo ? 'success' : 'neutral'
                                "
                            >
                                {{ participacao.ativo ? 'Ativo' : 'Saiu' }}
                            </StatusTag>
                        </li>
                    </ul>
                </section>

                <!--
                    Batismo e transferências não são copiados para cá: são as
                    próprias tabelas, lidas pelo vínculo com esta ficha. É o que
                    permite a mesma pessoa existir nos três módulos sem repetir
                    dado nenhum.
                -->
                <section
                    v-if="
                        batismos.length > 0 ||
                        transferencias.length > 0 ||
                        ebd.length > 0 ||
                        pgs.length > 0 ||
                        link_gabinete
                    "
                    class="adm-card p-5 sm:p-6"
                >
                    <div class="mb-4 flex items-center gap-2">
                        <Link2 class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">Vida na igreja</h3>
                    </div>

                    <Link
                        v-if="link_gabinete"
                        :href="
                            gabineteRoutes.pessoa.url({
                                tipo: 'membro',
                                id: membro.id,
                            })
                        "
                        class="mb-4 inline-block text-[13px] font-medium text-primary"
                    >
                        Atendimentos
                    </Link>

                    <div v-if="pgs.length > 0" class="mb-4">
                        <p class="field-label mb-2">Pequenos grupos</p>
                        <ul class="flex flex-col gap-1 text-[13px]">
                            <li
                                v-for="item in pgs"
                                :key="item.id"
                                class="flex justify-between gap-3"
                            >
                                <span>{{ item.nome }}</span>
                                <span class="text-muted-foreground">
                                    {{ formatarData(item.entrada) }}
                                    {{
                                        item.saida
                                            ? `a ${formatarData(item.saida)}`
                                            : 'até hoje'
                                    }}
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="ebd.length > 0" class="mb-4">
                        <p class="field-label mb-2">Escola Dominical</p>
                        <ul class="flex flex-col gap-1 text-[13px]">
                            <li
                                v-for="item in ebd"
                                :key="item.id"
                                class="flex justify-between gap-3"
                            >
                                <span
                                    >{{ item.classe }} ·
                                    {{ item.periodo }}</span
                                >
                                <span class="text-muted-foreground">
                                    {{
                                        item.percentual === null
                                            ? 'Sem aula ainda'
                                            : `${item.percentual}%`
                                    }}
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="batismos.length > 0">
                        <p class="field-label mb-2">Batismo</p>
                        <ul class="flex flex-col gap-2">
                            <li
                                v-for="candidatura in batismos"
                                :key="candidatura.id"
                                class="flex items-center justify-between gap-3 rounded-[10px] border border-border px-3 py-2.5"
                            >
                                <div class="flex min-w-0 flex-col">
                                    <Link
                                        :href="
                                            batismoRoutes.edit.url(
                                                candidatura.id,
                                            )
                                        "
                                        class="truncate text-[13px] font-medium hover:text-primary"
                                    >
                                        {{
                                            candidatura.turma_nome ??
                                            'Sem turma'
                                        }}
                                    </Link>
                                    <span
                                        class="text-[11.5px] text-muted-foreground"
                                    >
                                        <template
                                            v-if="candidatura.batismo_data"
                                        >
                                            Batizado em
                                            {{
                                                formatarData(
                                                    candidatura.batismo_data,
                                                )
                                            }}
                                            <template
                                                v-if="candidatura.batismo_local"
                                            >
                                                ·
                                                {{ candidatura.batismo_local }}
                                            </template>
                                        </template>
                                        <template v-else>
                                            Batismo ainda não registrado
                                        </template>
                                    </span>
                                </div>
                                <StatusTag :tone="candidatura.status_tom">
                                    {{ candidatura.status_rotulo }}
                                </StatusTag>
                            </li>
                        </ul>
                    </div>

                    <div
                        v-if="transferencias.length > 0"
                        :class="batismos.length > 0 ? 'mt-4' : ''"
                    >
                        <p class="field-label mb-2">Transferências de saída</p>
                        <ul class="flex flex-col gap-2">
                            <li
                                v-for="saida in transferencias"
                                :key="saida.id"
                                class="flex items-center justify-between gap-3 rounded-[10px] border border-border px-3 py-2.5"
                            >
                                <div class="flex min-w-0 flex-col">
                                    <span
                                        class="truncate text-[13px] font-medium"
                                    >
                                        {{ saida.igreja_destino }}
                                    </span>
                                    <span
                                        class="text-[11.5px] text-muted-foreground"
                                    >
                                        {{ formatarData(saida.data) }}
                                        <template v-if="saida.cidade_destino">
                                            · {{ saida.cidade_destino }}
                                            <template
                                                v-if="saida.estado_destino"
                                            >
                                                /{{ saida.estado_destino }}
                                            </template>
                                        </template>
                                    </span>
                                </div>
                                <MenuDeAcoes>
                                    <ItemDeAcao
                                        :icone="FileText"
                                        rotulo="Baixar carta em PDF"
                                        :href="
                                            transferenciasRoutes.carta.url(
                                                saida.id,
                                            )
                                        "
                                        externo
                                    />
                                </MenuDeAcoes>
                            </li>
                        </ul>
                    </div>
                </section>

                <section class="adm-card p-5 sm:p-6">
                    <div class="mb-4 flex items-center gap-2">
                        <Sparkles class="size-4 text-primary" />
                        <h3 class="adm-title text-sm">
                            Preferências e vida na igreja
                        </h3>
                    </div>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="field-label">Esporte</dt>
                            <dd class="text-sm">
                                {{ texto('preferencia_esporte') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Comida</dt>
                            <dd class="text-sm">
                                {{ texto('preferencia_comida') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Leitura</dt>
                            <dd class="text-sm">
                                {{ texto('preferencia_leitura') }}
                            </dd>
                        </div>
                        <div class="sm:col-span-3">
                            <dt class="field-label">Dons e talentos</dt>
                            <dd class="text-sm whitespace-pre-line">
                                {{ texto('talentos') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="field-label">Pertence a um PG</dt>
                            <dd class="text-sm">
                                {{ membro.pertence_pg ? 'Sim' : 'Não' }}
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="field-label">Qual PG</dt>
                            <dd class="text-sm">{{ texto('pg_qual') }}</dd>
                        </div>
                        <div class="sm:col-span-3">
                            <dt class="field-label">
                                Por que escolheu a IBPaz
                            </dt>
                            <dd class="text-sm whitespace-pre-line">
                                {{ texto('motivo_escolha_ibpaz') }}
                            </dd>
                        </div>
                        <div v-if="membro.observacoes" class="sm:col-span-3">
                            <dt class="field-label">
                                Observações da secretaria
                            </dt>
                            <dd class="text-sm whitespace-pre-line">
                                {{ texto('observacoes') }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>
        </div>
    </div>

    <Modal
        :open="modalStatus"
        title="Mudar status do membro"
        eyebrow="Histórico rastreável"
        max-width="lg"
        @close="modalStatus = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarStatus">
            <CampoSelect
                v-model="formStatus.status"
                label="Novo status"
                :opcoes="opcoes.status"
                :rotulo-vazio="null"
                :error="formStatus.errors.status"
            />
            <CampoData
                v-model="formStatus.data_mudanca"
                label="Data da mudança"
                :error="formStatus.errors.data_mudanca"
            />
            <CampoArea
                v-model="formStatus.motivo"
                label="Motivo"
                dica="Fica registrado no histórico do membro."
                :error="formStatus.errors.motivo"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalStatus = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formStatus.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarStatus"
            >
                {{ formStatus.processing ? 'Salvando...' : 'Registrar' }}
            </button>
        </template>
    </Modal>

    <Modal
        :open="modalTransferencia"
        title="Transferir membro para outra igreja"
        eyebrow="Gera a carta de transferência"
        max-width="lg"
        @close="modalTransferencia = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarTransferencia">
            <CampoTexto
                v-model="formTransferencia.igreja_destino"
                label="Igreja de destino"
                :error="formTransferencia.errors.igreja_destino"
            />

            <div class="grid gap-4 sm:grid-cols-[1fr_120px]">
                <CampoTexto
                    v-model="formTransferencia.cidade_destino"
                    label="Cidade"
                    :error="formTransferencia.errors.cidade_destino"
                />
                <CampoSelect
                    v-model="formTransferencia.estado_destino"
                    label="UF"
                    :opcoes="
                        UNIDADES_FEDERATIVAS.map((uf) => ({
                            value: uf,
                            label: uf,
                        }))
                    "
                    :error="formTransferencia.errors.estado_destino"
                />
            </div>

            <CampoData
                v-model="formTransferencia.data_transferencia"
                label="Data da transferência"
                :error="formTransferencia.errors.data_transferencia"
            />
            <CampoArea
                v-model="formTransferencia.observacoes"
                label="Observações para a carta"
                dica="Opcional — sai no corpo da carta de transferência."
                :error="formTransferencia.errors.observacoes"
            />

            <p
                class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                Ao registrar, o membro passa para o status
                <strong class="text-foreground">Transferido</strong> e a carta
                fica disponível na tela de Transferências.
            </p>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalTransferencia = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formTransferencia.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvarTransferencia"
            >
                {{
                    formTransferencia.processing
                        ? 'Registrando...'
                        : 'Registrar transferência'
                }}
            </button>
        </template>
    </Modal>
</template>
