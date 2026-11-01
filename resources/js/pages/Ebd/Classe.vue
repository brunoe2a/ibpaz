<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Pencil } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import Abas from '@/components/Abas.vue';
import ClasseFormModal from '@/components/ebd/ClasseFormModal.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import PessoaSelect from '@/components/PessoaSelect.vue';
import type { PessoaEncontrada } from '@/components/PessoaSelect.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import ebd from '@/routes/ebd';

type Opcao = { value: string; label: string };

const props = defineProps<{
    classe: {
        id: number;
        nome: string;
        congregacao_id: number;
        idade_minima: number | null;
        idade_maxima: number | null;
        ordem: number | null;
        ativa: boolean;
    };
    periodo: { id: number; nome: string; status: string } | null;
    periodos: Opcao[];
    alunos: {
        id: number;
        nome: string | null;
        status: string;
        status_rotulo: string;
        percentual: number | null;
    }[];
    professores: { id: number; nome: string | null; papel: string }[];
    aulas: {
        id: number;
        data: string;
        licao_numero: number | null;
        tema: string | null;
        oferta: string;
        presentes: number;
    }[];
    frequencia: number | null;
    precisam_de_contato: (string | null)[];
    outras_classes: Opcao[];
    membros: Opcao[];
    criancas: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Escola Dominical', href: '/ebd' },
            { title: 'Classe', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const aba = ref('alunos');
const modalEdicao = ref(false);
const crianca = ref<string | null>(null);
const transferindo = ref<number | null>(null);
const destino = ref<string | null>(null);

const urlDoPeriodo = computed(() => ({
    query: { periodo_id: props.periodo?.id },
}));

const novaAula = useForm({
    periodo_id: props.periodo?.id,
    data_aula: new Date().toLocaleDateString('en-CA'),
    licao_numero: null as number | null,
    tema: '',
    visitantes_qtd: 0,
    biblias_qtd: 0,
    revistas_qtd: 0,
    oferta: 0,
});

const professor = useForm({
    periodo_id: props.periodo?.id,
    membro_id: null as string | null,
    papel: 'titular' as string | null,
});

function aoFalhar(erros: Record<string, string>): void {
    toastError(Object.values(erros)[0]);
}

function matricular(tipo: string, pessoaId: number | string): void {
    router.post(
        ebd.matriculas.store.url(props.classe.id),
        { periodo_id: props.periodo?.id, tipo, pessoa_id: pessoaId },
        { preserveScroll: true, onError: aoFalhar },
    );
}

function escolher(pessoa: PessoaEncontrada): void {
    matricular(pessoa.tipo, pessoa.id);
}

function transferir(): void {
    if (transferindo.value && destino.value) {
        router.post(
            ebd.matriculas.transferir.url({
                classe: props.classe.id,
                matricula: transferindo.value,
            }),
            { classe_id: destino.value },
            {
                preserveScroll: true,
                onError: aoFalhar,
                onSuccess: () => {
                    transferindo.value = null;
                },
            },
        );
    }
}

function desistir(id: number): void {
    router.post(
        ebd.matriculas.desistir.url({ classe: props.classe.id, matricula: id }),
        {},
        { preserveScroll: true, onError: aoFalhar },
    );
}

function adicionarProfessor(): void {
    professor.post(ebd.professores.store.url(props.classe.id), {
        preserveScroll: true,
        onError: aoFalhar,
        onSuccess: () => professor.reset('membro_id'),
    });
}

function removerProfessor(id: number): void {
    router.delete(
        ebd.professores.destroy.url({ classe: props.classe.id, professor: id }),
        { preserveScroll: true },
    );
}

function registrarAula(): void {
    novaAula.post(ebd.aulas.store.url(props.classe.id), {
        preserveScroll: true,
        onError: aoFalhar,
    });
}

function trocarPeriodo(valor: string | null): void {
    router.get(ebd.classes.show.url(props.classe.id), { periodo_id: valor });
}
</script>

<template>
    <Head :title="classe.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="classe.nome"
            eyebrow="Classe"
            :description="
                frequencia === null
                    ? 'Ainda não houve aula neste período.'
                    : `Frequência do período: ${frequencia}%`
            "
        >
            <template v-if="periodo" #actions>
                <Link
                    :href="ebd.classes.chamada.url(classe.id, urlDoPeriodo)"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Chamada
                </Link>
                <a
                    :href="ebd.classes.caderneta.url(classe.id, urlDoPeriodo)"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Caderneta
                </a>
                <a
                    :href="ebd.classes.excel.url(classe.id, urlDoPeriodo)"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Excel
                </a>
                <button
                    v-if="pode('ebd.editar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modalEdicao = true"
                >
                    <Pencil class="size-4" />
                    Editar classe
                </button>
            </template>
        </PageHero>

        <div class="max-w-xs">
            <SimpleSelect
                :model-value="periodo ? String(periodo.id) : ''"
                :options="periodos"
                placeholder="Escolha o período"
                @update:model-value="trocarPeriodo"
            />
        </div>

        <p
            v-if="precisam_de_contato.length > 0"
            class="rounded-[10px] bg-warning-soft p-3 text-sm text-warning-soft-foreground"
        >
            Precisa de contato: {{ precisam_de_contato.join(', ') }}
        </p>

        <Abas
            v-model="aba"
            :abas="[
                { id: 'alunos', rotulo: 'Alunos' },
                { id: 'professores', rotulo: 'Professores' },
                { id: 'aulas', rotulo: 'Aulas' },
                { id: 'frequencia', rotulo: 'Frequência' },
            ]"
        />

        <section
            v-if="aba === 'alunos'"
            class="adm-card flex flex-col gap-4 p-5"
        >
            <div
                v-if="periodo && pode('ebd.cadastrar')"
                class="grid gap-3 sm:grid-cols-2"
            >
                <PessoaSelect
                    label="Matricular membro ou visitante"
                    @selecionar="escolher"
                />
                <div class="flex items-end gap-2">
                    <div class="flex-1">
                        <CampoSelect
                            v-model="crianca"
                            label="Ou criança"
                            :opcoes="criancas"
                        />
                    </div>
                    <button
                        type="button"
                        class="rounded-[10px] border border-border px-3 py-2.5 text-sm font-medium"
                        @click="crianca && matricular('crianca', crianca)"
                    >
                        Matricular
                    </button>
                </div>
            </div>

            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Aluno</th>
                        <th>Situação</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="aluno in alunos" :key="aluno.id">
                        <td class="font-medium">{{ aluno.nome }}</td>
                        <td>
                            <StatusTag
                                :tone="
                                    aluno.status === 'ativa'
                                        ? 'success'
                                        : 'neutral'
                                "
                            >
                                {{ aluno.status_rotulo }}
                            </StatusTag>
                        </td>
                        <td class="text-right text-[13px] font-medium">
                            <template
                                v-if="
                                    aluno.status === 'ativa' &&
                                    pode('ebd.editar')
                                "
                            >
                                <button
                                    type="button"
                                    class="mr-3 text-primary"
                                    @click="transferindo = aluno.id"
                                >
                                    Transferir
                                </button>
                                <button
                                    type="button"
                                    @click="desistir(aluno.id)"
                                >
                                    Desistiu
                                </button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div v-if="transferindo" class="flex items-end gap-2">
                <div class="w-64">
                    <CampoSelect
                        v-model="destino"
                        label="Transferir para"
                        :opcoes="outras_classes"
                    />
                </div>
                <button
                    type="button"
                    class="rounded-[10px] bg-primary px-3 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="transferir"
                >
                    Confirmar
                </button>
            </div>
        </section>

        <section
            v-else-if="aba === 'professores'"
            class="adm-card flex flex-col gap-3 p-5"
        >
            <div
                v-for="item in professores"
                :key="item.id"
                class="flex justify-between gap-3 text-sm"
            >
                <span>{{ item.nome }} · {{ item.papel }}</span>
                <button
                    v-if="pode('ebd.editar')"
                    type="button"
                    class="text-[13px] font-medium text-destructive"
                    @click="removerProfessor(item.id)"
                >
                    Remover
                </button>
            </div>
            <form
                v-if="periodo && pode('ebd.cadastrar')"
                class="grid gap-3 sm:grid-cols-3"
                @submit.prevent="adicionarProfessor"
            >
                <CampoSelect
                    v-model="professor.membro_id"
                    label="Membro"
                    :opcoes="membros"
                />
                <CampoSelect
                    v-model="professor.papel"
                    label="Papel"
                    :opcoes="[
                        { value: 'titular', label: 'Titular' },
                        { value: 'auxiliar', label: 'Auxiliar' },
                    ]"
                    :rotulo-vazio="null"
                />
                <button
                    type="submit"
                    class="self-end rounded-[10px] border border-border px-3 py-2.5 text-sm font-medium"
                >
                    Adicionar
                </button>
            </form>
        </section>

        <section
            v-else-if="aba === 'aulas'"
            class="adm-card flex flex-col gap-4 p-5"
        >
            <form
                v-if="periodo && pode('ebd.cadastrar')"
                class="grid gap-3 sm:grid-cols-4"
                @submit.prevent="registrarAula"
            >
                <div>
                    <label class="field-label">Data</label>
                    <input
                        v-model="novaAula.data_aula"
                        type="date"
                        class="field-input"
                    />
                </div>
                <CampoTexto v-model="novaAula.tema" label="Tema" />
                <div>
                    <label class="field-label">Lição</label>
                    <input
                        v-model.number="novaAula.licao_numero"
                        type="number"
                        min="1"
                        class="field-input"
                    />
                </div>
                <button
                    type="submit"
                    class="self-end rounded-[10px] bg-primary px-3 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Registrar aula
                </button>
            </form>
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Lição</th>
                        <th>Tema</th>
                        <th>Presentes</th>
                        <th class="text-right">Oferta</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="aula in aulas" :key="aula.id">
                        <td>{{ formatarData(aula.data) }}</td>
                        <td>{{ aula.licao_numero }}</td>
                        <td>{{ aula.tema }}</td>
                        <td>{{ aula.presentes }}</td>
                        <td class="text-right tabular-nums">
                            {{ formatarMoeda(aula.oferta) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section v-else class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Aluno</th>
                        <th class="text-right">Frequência</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="aluno in alunos" :key="aluno.id">
                        <td>{{ aluno.nome }}</td>
                        <td class="text-right">
                            {{
                                aluno.percentual === null
                                    ? 'Sem aula'
                                    : `${aluno.percentual}%`
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <ClasseFormModal
        :open="modalEdicao"
        :classe="classe"
        @close="modalEdicao = false"
    />
</template>
