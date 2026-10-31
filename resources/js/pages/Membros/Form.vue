<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Church,
    Droplets,
    HeartHandshake,
    Save,
    Sparkles,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import FichaDadosPessoais from '@/components/ficha/FichaDadosPessoais.vue';
import FichaDadosProfissionais from '@/components/ficha/FichaDadosProfissionais.vue';
import FichaFamilia from '@/components/ficha/FichaFamilia.vue';
import SecaoFicha from '@/components/ficha/SecaoFicha.vue';
import InputError from '@/components/InputError.vue';
import PageHero from '@/components/PageHero.vue';
import { fornecerFicha } from '@/composables/useFichaCompartilhada';
import type { FichaCompartilhada } from '@/composables/useFichaCompartilhada';
import { useSwal } from '@/composables/useSwal';
import {
    formatarCep,
    formatarTelefone,
    UNIDADES_FEDERATIVAS,
} from '@/lib/mascaras';
import * as membrosRoutes from '@/routes/membros';
import type { FilhoDaFicha, OpcoesDaFicha } from '@/types/ficha';

type FichaMembro = Record<string, unknown> & {
    id: number;
    foto_url: string | null;
    filhos: FilhoDaFicha[];
};

const props = defineProps<{
    membro: FichaMembro | null;
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
    opcoes: OpcoesDaFicha;
    forma_entrada_sugerida: string | null;
    visitante_origem: (Record<string, unknown> & { id: number }) | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Membros', href: '/membros' },
            { title: 'Ficha', href: '/membros' },
        ],
    },
});

const { toastError } = useSwal();

const editando = computed(() => props.membro !== null);

/** Lê um campo da ficha vinda do servidor, já normalizado para o formulário. */
function campo(nome: string, padrao: string | null = null): string | null {
    const valor = (props.membro ?? props.visitante_origem)?.[nome];

    return valor === undefined || valor === null ? padrao : String(valor);
}

const form = useForm({
    visitante_id: props.visitante_origem?.id ?? null,
    congregacao_id:
        (props.membro?.congregacao_id as number | undefined) ??
        (props.visitante_origem?.congregacao_id as number | undefined) ??
        props.congregacao_padrao,
    forma_entrada:
        campo('forma_entrada') ??
        props.forma_entrada_sugerida ??
        'cadastro_inicial',
    cargo: campo('cargo', '') ?? '',
    data_recebimento: campo('data_recebimento'),

    nome: campo('nome', '') ?? '',
    cpf: campo('cpf', '') ?? '',
    sexo: campo('sexo', '') ?? '',
    estado_civil: campo('estado_civil'),
    data_nascimento: campo('data_nascimento'),
    natural_de: campo('natural_de'),
    nome_pai: campo('nome_pai'),
    nome_mae: campo('nome_mae'),
    endereco: campo('endereco'),
    bairro: campo('bairro'),
    cidade: campo('cidade', '') ?? '',
    estado: campo('estado', '') ?? '',
    cep: formatarCep(campo('cep')),
    telefone_residencial: formatarTelefone(campo('telefone_residencial')),
    celular: formatarTelefone(campo('celular')),
    email: campo('email'),

    ocupacao_principal: campo('ocupacao_principal'),
    empresa: campo('empresa'),
    telefone_empresa: formatarTelefone(campo('telefone_empresa')),
    endereco_empresa: campo('endereco_empresa'),
    escolaridade: campo('escolaridade'),
    curso_formacao: campo('curso_formacao'),

    batismo_data: campo('batismo_data'),
    batismo_igreja: campo('batismo_igreja'),
    batismo_cidade: campo('batismo_cidade'),
    batismo_estado: campo('batismo_estado'),

    igreja_anterior_nome: campo('igreja_anterior_nome'),
    igreja_anterior_cidade: campo('igreja_anterior_cidade'),
    igreja_anterior_estado: campo('igreja_anterior_estado'),

    preferencia_esporte: campo('preferencia_esporte'),
    preferencia_comida: campo('preferencia_comida'),
    preferencia_leitura: campo('preferencia_leitura'),
    talentos: campo('talentos'),

    conjuge_nome: campo('conjuge_nome'),
    conjuge_membro_id: (campo('conjuge_membro_id') as number | null) ?? null,
    conjuge_escolaridade: campo('conjuge_escolaridade'),
    conjuge_profissao: campo('conjuge_profissao'),
    conjuge_religiao: campo('conjuge_religiao'),
    data_casamento: campo('data_casamento'),
    filhos: (props.membro?.filhos ?? []) as FilhoDaFicha[],

    pertence_pg: Boolean(props.membro?.pertence_pg ?? false),
    pg_qual: campo('pg_qual'),
    motivo_escolha_ibpaz: campo('motivo_escolha_ibpaz'),
    observacoes: campo('observacoes'),

    foto: null as File | null,
    remover_foto: false,
    _method: editando.value ? 'put' : 'post',
});

// Os blocos de ficha (`FichaDadosPessoais`, `FichaDadosProfissionais`,
// `FichaFamilia`) escrevem neste mesmo formulário — ver useFichaCompartilhada.
fornecerFicha(form as unknown as FichaCompartilhada<Record<string, unknown>>);

const previewFoto = ref<string | null>(props.membro?.foto_url ?? null);

const veioPorTransferencia = computed(
    () => form.forma_entrada === 'transferencia',
);

const secoes = [
    { id: 'identificacao', titulo: 'Identificação' },
    { id: 'dados-pessoais', titulo: 'Dados pessoais' },
    { id: 'dados-profissionais', titulo: 'Dados profissionais' },
    { id: 'batismo', titulo: 'Batismo' },
    { id: 'igreja-anterior', titulo: 'Igreja anterior' },
    { id: 'preferencias', titulo: 'Preferências' },
    { id: 'familia', titulo: 'Família' },
    { id: 'vida-na-igreja', titulo: 'Vida na igreja' },
];

function selecionarFoto(evento: Event): void {
    const arquivo = (evento.target as HTMLInputElement).files?.[0] ?? null;
    form.foto = arquivo;
    form.remover_foto = false;
    previewFoto.value = arquivo ? URL.createObjectURL(arquivo) : null;
}

function removerFoto(): void {
    form.foto = null;
    form.remover_foto = true;
    previewFoto.value = null;
}

function salvar(): void {
    const opcoes = {
        forceFormData: true,
        onError: () => {
            toastError('Confira os campos destacados e tente novamente.');
        },
    };

    if (props.membro) {
        // multipart não sobe em PUT nativo — daí o `_method`.
        form.post(membrosRoutes.update.url(props.membro.id), opcoes);
    } else {
        form.post(membrosRoutes.store.url(), opcoes);
    }
}
</script>

<template>
    <Head :title="editando ? 'Editar ficha' : 'Novo membro'" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="editando ? 'Editar ficha de ' : 'Nova ficha de '"
            title-accent="membro"
            description="A ficha reproduz o formulário impresso da IBPaz. Só nome e congregação são obrigatórios — o resto pode ser completado com o tempo."
        >
            <template #actions>
                <Link
                    :href="membrosRoutes.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
                <button
                    type="button"
                    :disabled="form.processing"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    @click="salvar"
                >
                    <Save class="size-4" />
                    {{ form.processing ? 'Salvando...' : 'Salvar ficha' }}
                </button>
            </template>
        </PageHero>

        <div class="grid gap-6 xl:grid-cols-[200px_1fr]">
            <!-- Índice de seções -->
            <nav class="hidden xl:block">
                <div class="adm-card sticky top-24 p-3">
                    <p class="adm-eyebrow mb-2 px-2">Seções da ficha</p>
                    <ul class="flex flex-col">
                        <li v-for="secao in secoes" :key="secao.id">
                            <a
                                :href="`#${secao.id}`"
                                class="block rounded-lg px-2 py-1.5 text-[13px] text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                            >
                                {{ secao.titulo }}
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <form class="flex flex-col gap-5" @submit.prevent="salvar">
                <!-- Identificação -->
                <SecaoFicha
                    id="identificacao"
                    titulo="Identificação"
                    descricao="Congregação, foto e como este membro entrou na igreja."
                    :icone="Church"
                >
                    <div class="flex flex-col gap-5 sm:flex-row">
                        <div class="flex flex-col items-center gap-2">
                            <AvatarPessoa
                                :nome="form.nome || '?'"
                                :url="previewFoto"
                                :tamanho="96"
                            />
                            <input
                                type="file"
                                accept="image/*"
                                class="max-w-[170px] text-[11px] text-muted-foreground file:mr-2 file:rounded-md file:border-0 file:bg-secondary file:px-2 file:py-1 file:text-[11px] file:font-medium file:text-foreground"
                                @change="selecionarFoto"
                            />
                            <button
                                v-if="previewFoto"
                                type="button"
                                class="text-[11.5px] font-medium text-destructive"
                                @click="removerFoto"
                            >
                                Remover foto
                            </button>
                            <InputError :message="form.errors.foto" />
                        </div>

                        <div class="grid flex-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="field-label">Congregação *</label>
                                <CongregacaoSelect
                                    v-model="form.congregacao_id"
                                    :congregacoes="congregacoes"
                                    class="mt-1"
                                />
                                <InputError
                                    :message="form.errors.congregacao_id"
                                />
                            </div>
                            <CampoSelect
                                v-model="form.forma_entrada"
                                label="Forma de entrada *"
                                :opcoes="opcoes.formas_entrada"
                                :rotulo-vazio="null"
                                :error="form.errors.forma_entrada"
                            />
                            <CampoSelect
                                v-model="form.cargo"
                                label="Cargo"
                                :opcoes="opcoes.cargos"
                                :error="form.errors.cargo"
                            />
                            <CampoData
                                v-model="form.data_recebimento"
                                label="Data de recebimento como membro"
                                :error="form.errors.data_recebimento"
                            />
                        </div>
                    </div>
                </SecaoFicha>

                <FichaDadosPessoais
                    :opcoes="opcoes"
                    :sexo-obrigatorio="false"
                />

                <FichaDadosProfissionais :opcoes="opcoes" />

                <!-- Batismo -->
                <SecaoFicha id="batismo" titulo="Batismo" :icone="Droplets">
                    <div class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-2">
                            <CampoData
                                v-model="form.batismo_data"
                                label="Data do batismo"
                                :error="form.errors.batismo_data"
                            />
                        </div>
                        <div class="sm:col-span-4">
                            <CampoTexto
                                v-model="form.batismo_igreja"
                                label="Igreja onde foi batizado"
                                :error="form.errors.batismo_igreja"
                            />
                        </div>
                        <div class="sm:col-span-4">
                            <CampoTexto
                                v-model="form.batismo_cidade"
                                label="Cidade"
                                :error="form.errors.batismo_cidade"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <CampoSelect
                                v-model="form.batismo_estado"
                                label="Estado"
                                :opcoes="
                                    UNIDADES_FEDERATIVAS.map((uf) => ({
                                        value: uf,
                                        label: uf,
                                    }))
                                "
                                :error="form.errors.batismo_estado"
                            />
                        </div>
                    </div>
                </SecaoFicha>

                <!-- Igreja anterior -->
                <SecaoFicha
                    id="igreja-anterior"
                    titulo="Igreja anterior"
                    :descricao="
                        veioPorTransferencia
                            ? 'Obrigatório para quem entrou por transferência.'
                            : 'Preencha se o membro veio de outra igreja.'
                    "
                    :icone="Church"
                >
                    <div class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-3">
                            <CampoTexto
                                v-model="form.igreja_anterior_nome"
                                :label="`Nome da igreja${veioPorTransferencia ? ' *' : ''}`"
                                :error="form.errors.igreja_anterior_nome"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <CampoTexto
                                v-model="form.igreja_anterior_cidade"
                                :label="`Cidade${veioPorTransferencia ? ' *' : ''}`"
                                :error="form.errors.igreja_anterior_cidade"
                            />
                        </div>
                        <div class="sm:col-span-1">
                            <CampoSelect
                                v-model="form.igreja_anterior_estado"
                                :label="`UF${veioPorTransferencia ? ' *' : ''}`"
                                :opcoes="
                                    UNIDADES_FEDERATIVAS.map((uf) => ({
                                        value: uf,
                                        label: uf,
                                    }))
                                "
                                :error="form.errors.igreja_anterior_estado"
                            />
                        </div>
                    </div>
                </SecaoFicha>

                <!-- Preferências -->
                <SecaoFicha
                    id="preferencias"
                    titulo="Preferências e talentos"
                    descricao="Ajuda a liderança a conhecer o membro e a convidá-lo para o lugar certo."
                    :icone="Sparkles"
                >
                    <div class="grid gap-4 sm:grid-cols-3">
                        <CampoTexto
                            v-model="form.preferencia_esporte"
                            label="Esporte preferido"
                            :error="form.errors.preferencia_esporte"
                        />
                        <CampoTexto
                            v-model="form.preferencia_comida"
                            label="Comida preferida"
                            :error="form.errors.preferencia_comida"
                        />
                        <CampoTexto
                            v-model="form.preferencia_leitura"
                            label="Leitura preferida"
                            :error="form.errors.preferencia_leitura"
                        />
                    </div>
                    <div class="mt-4">
                        <CampoArea
                            v-model="form.talentos"
                            label="Dons e talentos"
                            placeholder="Canto, instrumento, ensino, cozinha, artesanato..."
                            :error="form.errors.talentos"
                        />
                    </div>
                </SecaoFicha>

                <FichaFamilia :opcoes="opcoes" />

                <!-- Vida na igreja -->
                <SecaoFicha
                    id="vida-na-igreja"
                    titulo="Vida na igreja"
                    :icone="HeartHandshake"
                >
                    <div class="grid gap-4 sm:grid-cols-3">
                        <label
                            class="flex cursor-pointer items-center gap-2.5 self-end pb-2 text-sm"
                        >
                            <input
                                v-model="form.pertence_pg"
                                type="checkbox"
                                class="size-4 rounded border-border accent-[var(--primary)]"
                            />
                            Pertence a um PG
                        </label>
                        <div class="sm:col-span-2">
                            <CampoTexto
                                v-model="form.pg_qual"
                                label="Qual PG"
                                :error="form.errors.pg_qual"
                            />
                        </div>
                    </div>

                    <div class="mt-4 flex flex-col gap-4">
                        <CampoArea
                            v-model="form.motivo_escolha_ibpaz"
                            label="Por que você escolheu a Igreja Batista da Paz"
                            :error="form.errors.motivo_escolha_ibpaz"
                        />
                        <CampoArea
                            v-model="form.observacoes"
                            label="Observações internas"
                            dica="Uso da secretaria — não aparece na ficha impressa."
                            :error="form.errors.observacoes"
                        />
                    </div>
                </SecaoFicha>

                <div class="flex justify-end gap-3 pb-4">
                    <Link
                        :href="membrosRoutes.index.url()"
                        class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    >
                        Cancelar
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    >
                        <Save class="size-4" />
                        {{ form.processing ? 'Salvando...' : 'Salvar ficha' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
