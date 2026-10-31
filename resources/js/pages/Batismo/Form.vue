<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    GraduationCap,
    HeartHandshake,
    Link2,
    Save,
} from 'lucide-vue-next';
import { computed } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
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
import { formatarCep, formatarTelefone } from '@/lib/mascaras';
import * as batismoRoutes from '@/routes/batismo';
import * as membrosRoutes from '@/routes/membros';
import type { FilhoDaFicha, OpcoesDaFicha } from '@/types/ficha';

type FichaCandidato = Record<string, unknown> & {
    /** `null` na ficha pré-preenchida a partir de um membro (ainda não existe). */
    id: number | null;
    filhos: FilhoDaFicha[];
};

const props = defineProps<{
    candidato: FichaCandidato | null;
    /** Ficha ligada ao cadastro de um membro — sem redigitação. */
    membro_vinculado: { id: number; nome: string } | null;
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
    turmas: { value: string; label: string }[];
    opcoes: OpcoesDaFicha;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Batismo', href: '/batismo' },
            { title: 'Ficha de batismo', href: '/batismo' },
        ],
    },
});

const { toastError } = useSwal();

const editando = computed(
    () =>
        props.candidato !== null &&
        props.candidato.id !== null &&
        props.candidato.id !== undefined,
);

/** Ficha ligada a um membro: o cadastro dele é a fonte da verdade. */
const vinculadaAMembro = computed(() => props.membro_vinculado !== null);

function campo(nome: string, padrao: string | null = null): string | null {
    const valor = props.candidato?.[nome];

    return valor === undefined || valor === null ? padrao : String(valor);
}

const form = useForm({
    congregacao_id:
        (props.candidato?.congregacao_id as number | undefined) ??
        props.congregacao_padrao,
    turma_batismo_id: campo('turma_batismo_id'),
    status: campo('status', 'inscrito'),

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

    talentos: campo('talentos'),

    conjuge_nome: campo('conjuge_nome'),
    conjuge_membro_id: (campo('conjuge_membro_id') as number | null) ?? null,
    conjuge_escolaridade: campo('conjuge_escolaridade'),
    conjuge_profissao: campo('conjuge_profissao'),
    conjuge_religiao: campo('conjuge_religiao'),
    data_casamento: campo('data_casamento'),
    filhos: (props.candidato?.filhos ?? []) as FilhoDaFicha[],

    pertence_pg: Boolean(props.candidato?.pertence_pg ?? false),
    pg_qual: campo('pg_qual'),
    motivo_escolha_ibpaz: campo('motivo_escolha_ibpaz'),
    deseja_ser_membro: Boolean(props.candidato?.deseja_ser_membro ?? true),
    membro_id: props.membro_vinculado?.id ?? null,
    visitante_id: (props.candidato?.visitante_id as number | undefined) ?? null,
});

fornecerFicha(form as unknown as FichaCompartilhada<Record<string, unknown>>);

const secoes = [
    { id: 'inscricao', titulo: 'Inscrição' },
    { id: 'dados-pessoais', titulo: 'Dados pessoais' },
    { id: 'dados-profissionais', titulo: 'Dados profissionais' },
    { id: 'familia', titulo: 'Família' },
    { id: 'responda', titulo: 'Responda' },
];

function salvar(): void {
    const opcoes = {
        onError: () =>
            toastError('Confira os campos destacados e tente novamente.'),
    };

    const id = props.candidato?.id ?? null;

    if (id !== null) {
        form.put(batismoRoutes.update.url(id), opcoes);
    } else {
        form.post(batismoRoutes.store.url(), opcoes);
    }
}
</script>

<template>
    <Head :title="editando ? 'Editar ficha de batismo' : 'Novo candidato'" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="editando ? 'Editar ficha de ' : 'Nova ficha de '"
            title-accent="batismo"
            description="A ficha reproduz o formulário impresso de batismo da IBPaz. Ao registrar o batismo, esses dados viram a ficha de membro sem redigitação."
        >
            <template #actions>
                <Link
                    :href="batismoRoutes.index.url()"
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
                <!--
                    Ficha ligada a um cadastro: quem edita os dados pessoais é a
                    ficha do membro. Repetir a edição aqui criaria duas versões
                    da mesma pessoa — o problema que o vínculo resolve.
                -->
                <div
                    v-if="membro_vinculado"
                    class="flex flex-wrap items-center gap-2 rounded-[10px] border border-[color:var(--primary)]/30 bg-accent px-4 py-3 text-[13px]"
                >
                    <Link2 class="size-4 shrink-0 text-primary" />
                    <span>
                        Ficha vinculada ao cadastro de
                        <strong>{{ membro_vinculado.nome }}</strong
                        >. Os dados vieram do cadastro e o batismo será
                        registrado na ficha dele.
                    </span>
                    <Link
                        :href="membrosRoutes.show.url(membro_vinculado.id)"
                        class="ml-auto font-medium text-primary"
                    >
                        Abrir cadastro
                    </Link>
                </div>

                <SecaoFicha
                    id="inscricao"
                    titulo="Inscrição"
                    descricao="Congregação e turma de aulas do candidato."
                    :icone="GraduationCap"
                >
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="field-label">Congregação *</label>
                            <CongregacaoSelect
                                v-model="form.congregacao_id"
                                :congregacoes="congregacoes"
                                class="mt-1"
                            />
                            <InputError :message="form.errors.congregacao_id" />
                        </div>
                        <CampoSelect
                            v-model="form.turma_batismo_id"
                            label="Turma"
                            :opcoes="turmas"
                            rotulo-vazio="Sem turma"
                            :error="form.errors.turma_batismo_id"
                        />
                        <CampoSelect
                            v-model="form.status"
                            label="Situação"
                            :opcoes="opcoes.status"
                            :rotulo-vazio="null"
                            :error="form.errors.status"
                        />
                    </div>
                </SecaoFicha>

                <FichaDadosPessoais :opcoes="opcoes" />
                <FichaDadosProfissionais :opcoes="opcoes" />

                <SecaoFicha
                    id="dons-talentos"
                    titulo="Dons e talentos"
                    :icone="HeartHandshake"
                >
                    <CampoArea
                        v-model="form.talentos"
                        label="Dons e talentos"
                        placeholder="Canto, instrumento, ensino, cozinha, artesanato..."
                        :error="form.errors.talentos"
                    />
                </SecaoFicha>

                <FichaFamilia :opcoes="opcoes" />

                <SecaoFicha
                    id="responda"
                    titulo="Responda"
                    descricao="Perguntas da ficha física de batismo."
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

                    <div class="mt-4">
                        <CampoArea
                            v-model="form.motivo_escolha_ibpaz"
                            label="Por que você escolheu a Igreja Batista da Paz"
                            :error="form.errors.motivo_escolha_ibpaz"
                        />
                    </div>

                    <label
                        v-if="!vinculadaAMembro"
                        class="mt-4 flex cursor-pointer items-start gap-3 rounded-[10px] border border-border p-4"
                    >
                        <input
                            v-model="form.deseja_ser_membro"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-border accent-[var(--primary)]"
                        />
                        <span class="flex flex-col gap-0.5">
                            <span class="text-sm font-medium">
                                Deseja se tornar membro da IBPaz
                            </span>
                            <span class="text-[12px] text-muted-foreground">
                                Marcado: ao registrar o batismo, a ficha de
                                membro é criada automaticamente com estes dados.
                            </span>
                        </span>
                    </label>

                    <p
                        v-else
                        class="mt-4 rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
                    >
                        Já é membro da IBPaz — o batismo será registrado na
                        ficha existente.
                    </p>
                </SecaoFicha>

                <div class="flex justify-end gap-3 pb-4">
                    <Link
                        :href="batismoRoutes.index.url()"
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
