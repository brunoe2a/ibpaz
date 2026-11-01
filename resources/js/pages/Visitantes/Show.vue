<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CalendarPlus,
    HeartHandshake,
    ListChecks,
    MessageCircle,
    Pencil,
    Trash2,
    UserCheck,
    UserMinus,
    Waves,
} from 'lucide-vue-next';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData, formatarTelefone } from '@/lib/mascaras';
import * as batismoRoutes from '@/routes/batismo';
import * as membrosRoutes from '@/routes/membros';
import * as tarefasRoutes from '@/routes/tarefas';
import * as visitantesRoutes from '@/routes/visitantes';
import * as acompanhamentosRoutes from '@/routes/visitantes/acompanhamentos';
import * as visitasRoutes from '@/routes/visitantes/visitas';

type Opcao = { value: string; label: string };

type Visitante = {
    id: number;
    nome: string;
    celular: string | null;
    email: string | null;
    bairro: string | null;
    cidade: string | null;
    como_conheceu: string | null;
    igreja_de_origem: string | null;
    aceita_contato: boolean;
    observacoes: string | null;
    congregacao_id: number;
    convidado_por_membro_id: number | null;
    membro_id: number | null;
    sexo: string | null;
    data_nascimento: string | null;
    primeira_visita_em: string | null;
    ultima_visita_em: string | null;
    ultimo_contato_em: string | null;
    congregacao_nome: string | null;
    convidado_por_nome: string | null;
    responsavel_nome: string | null;
    origem_rotulo: string;
    categoria: string;
    categoria_rotulo: string;
    categoria_tom: string;
    situacao: string;
    situacao_rotulo: string;
    situacao_tom: string;
    pode_virar_membro: boolean;
    sugerir_congregado: boolean;
    sugerir_sem_retorno: boolean;
};

const props = defineProps<{
    visitante: Visitante;
    linha_do_tempo: {
        chave: string;
        tipo: string;
        titulo: string;
        data: string;
        texto: string | null;
        autor: string | null;
        proximo_contato_em: string | null;
    }[];
    membros: Opcao[];
    opcoes: { sexos: Opcao[]; tipos_contato: Opcao[] };
    hoje: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Visitantes e congregados', href: '/visitantes' },
            { title: 'Cadastro', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmAction, confirmDelete, toastError } = useSwal();

const modalVisita = ref(false);
const modalContato = ref(false);
const modalEditar = ref(false);

const formVisita = useForm({
    data_visita: props.hoje,
    ocasiao: null as string | null,
});

const formContato = useForm({
    data_contato: props.hoje,
    tipo: 'ligacao' as string | null,
    resultado: null as string | null,
    proximo_contato_em: null as string | null,
});

const formEditar = useForm({
    congregacao_id: props.visitante.congregacao_id,
    nome: props.visitante.nome,
    sexo: props.visitante.sexo,
    data_nascimento: props.visitante.data_nascimento,
    celular: props.visitante.celular,
    email: props.visitante.email,
    bairro: props.visitante.bairro,
    cidade: props.visitante.cidade,
    como_conheceu: props.visitante.como_conheceu,
    convidado_por_membro_id: props.visitante.convidado_por_membro_id
        ? String(props.visitante.convidado_por_membro_id)
        : null,
    igreja_de_origem: props.visitante.igreja_de_origem,
    aceita_contato: props.visitante.aceita_contato,
    observacoes: props.visitante.observacoes,
});

const aoFalhar = () => toastError('Confira os dados destacados.');

function salvarVisita(): void {
    formVisita.post(visitasRoutes.store.url(props.visitante.id), {
        preserveScroll: true,
        onError: aoFalhar,
        onSuccess: () => {
            modalVisita.value = false;
            formVisita.reset('ocasiao');
        },
    });
}

function salvarContato(): void {
    formContato.post(acompanhamentosRoutes.store.url(props.visitante.id), {
        preserveScroll: true,
        onError: aoFalhar,
        onSuccess: () => {
            modalContato.value = false;
            formContato.reset('resultado', 'proximo_contato_em');
        },
    });
}

function salvarEdicao(): void {
    formEditar.put(visitantesRoutes.update.url(props.visitante.id), {
        preserveScroll: true,
        onError: aoFalhar,
        onSuccess: () => {
            modalEditar.value = false;
        },
    });
}

async function tornarCongregado(): Promise<void> {
    const confirmado = await confirmAction(
        'Tornar congregado?',
        `${props.visitante.nome} passa a contar como congregado.`,
        'Tornar congregado',
    );

    if (confirmado) {
        router.post(
            visitantesRoutes.congregado.url(props.visitante.id),
            {},
            { preserveScroll: true },
        );
    }
}

async function marcarSemRetorno(): Promise<void> {
    const confirmado = await confirmAction(
        'Marcar como sem retorno?',
        'A pessoa sai da lista de quem precisa de contato.',
        'Marcar',
    );

    if (confirmado) {
        router.post(
            visitantesRoutes.semRetorno.url(props.visitante.id),
            {},
            { preserveScroll: true },
        );
    }
}

function excluir(): void {
    void confirmDelete(
        `O cadastro de ${props.visitante.nome} será removido.`,
        visitantesRoutes.destroy.url(props.visitante.id),
    );
}
</script>

<template>
    <Head :title="visitante.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="visitante.nome"
            :eyebrow="visitante.congregacao_nome ?? undefined"
            :description="`Chegou por: ${visitante.origem_rotulo}`"
        >
            <template #actions>
                <template v-if="pode('visitantes.cadastrar')">
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                        @click="modalVisita = true"
                    >
                        <CalendarPlus class="size-4" />
                        Registrar visita
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                        @click="modalContato = true"
                    >
                        <MessageCircle class="size-4" />
                        Registrar contato
                    </button>
                </template>
            </template>
        </PageHero>

        <div
            v-if="visitante.sugerir_congregado && pode('visitantes.editar')"
            class="adm-card flex flex-wrap items-center justify-between gap-3 p-4"
        >
            <p class="text-sm">
                Já são várias visitas. Quer tornar {{ visitante.nome }}
                congregado?
            </p>
            <button
                type="button"
                class="text-sm font-medium text-primary"
                @click="tornarCongregado"
            >
                Tornar congregado
            </button>
        </div>

        <div
            v-if="visitante.sugerir_sem_retorno && pode('visitantes.editar')"
            class="adm-card flex flex-wrap items-center justify-between gap-3 p-4"
        >
            <p class="text-sm">Sem visitas há mais de 90 dias.</p>
            <button
                type="button"
                class="text-sm font-medium text-primary"
                @click="marcarSemRetorno"
            >
                Marcar como sem retorno
            </button>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
            <section class="adm-card flex flex-col gap-4 p-5">
                <div class="flex flex-wrap gap-2">
                    <StatusTag :tone="visitante.categoria_tom">
                        {{ visitante.categoria_rotulo }}
                    </StatusTag>
                    <StatusTag :tone="visitante.situacao_tom">
                        {{ visitante.situacao_rotulo }}
                    </StatusTag>
                </div>

                <dl class="flex flex-col gap-3 text-sm">
                    <div>
                        <dt class="adm-eyebrow">Celular</dt>
                        <dd>
                            {{ formatarTelefone(visitante.celular) || '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">E-mail</dt>
                        <dd class="break-all">{{ visitante.email || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Bairro</dt>
                        <dd>{{ visitante.bairro || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Como conheceu</dt>
                        <dd>{{ visitante.como_conheceu || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Convidado por</dt>
                        <dd>{{ visitante.convidado_por_nome || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Primeira visita</dt>
                        <dd>
                            {{
                                formatarData(visitante.primeira_visita_em) ||
                                '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Último contato</dt>
                        <dd>
                            {{
                                formatarData(visitante.ultimo_contato_em) || '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Aceita contato</dt>
                        <dd>{{ visitante.aceita_contato ? 'Sim' : 'Não' }}</dd>
                    </div>
                    <div v-if="visitante.observacoes">
                        <dt class="adm-eyebrow">Observações</dt>
                        <dd class="whitespace-pre-line">
                            {{ visitante.observacoes }}
                        </dd>
                    </div>
                </dl>

                <div class="flex flex-col gap-2 border-t border-border pt-4">
                    <Link
                        v-if="visitante.membro_id"
                        :href="membrosRoutes.show.url(visitante.membro_id)"
                        class="inline-flex items-center gap-2 text-sm font-medium text-primary"
                    >
                        <UserCheck class="size-4" />
                        Ver ficha de membro
                    </Link>

                    <template v-if="visitante.pode_virar_membro">
                        <button
                            v-if="
                                visitante.categoria === 'visitante' &&
                                pode('visitantes.editar')
                            "
                            type="button"
                            class="inline-flex items-center gap-2 text-sm font-medium hover:text-primary"
                            @click="tornarCongregado"
                        >
                            <HeartHandshake class="size-4" />
                            Tornar congregado
                        </button>
                        <Link
                            v-if="pode('membros.cadastrar')"
                            :href="
                                membrosRoutes.create.url({
                                    query: { visitante: visitante.id },
                                })
                            "
                            class="inline-flex items-center gap-2 text-sm font-medium hover:text-primary"
                        >
                            <UserCheck class="size-4" />
                            Tornar membro
                        </Link>
                        <Link
                            v-if="pode('tarefas.cadastrar')"
                            :href="
                                tarefasRoutes.index.url({
                                    query: {
                                        origem_tipo: 'visitante',
                                        origem_id: visitante.id,
                                    },
                                })
                            "
                            class="inline-flex items-center gap-2 text-sm font-medium hover:text-primary"
                        >
                            <ListChecks class="size-4" />
                            Criar tarefa
                        </Link>
                        <Link
                            v-if="pode('batismo.cadastrar')"
                            :href="
                                batismoRoutes.create.url({
                                    query: { visitante_id: visitante.id },
                                })
                            "
                            class="inline-flex items-center gap-2 text-sm font-medium hover:text-primary"
                        >
                            <Waves class="size-4" />
                            Inscrever no batismo
                        </Link>
                        <button
                            v-if="
                                visitante.situacao !== 'sem_retorno' &&
                                pode('visitantes.editar')
                            "
                            type="button"
                            class="inline-flex items-center gap-2 text-sm font-medium hover:text-primary"
                            @click="marcarSemRetorno"
                        >
                            <UserMinus class="size-4" />
                            Marcar como sem retorno
                        </button>
                    </template>

                    <button
                        v-if="pode('visitantes.editar')"
                        type="button"
                        class="inline-flex items-center gap-2 text-sm font-medium hover:text-primary"
                        @click="modalEditar = true"
                    >
                        <Pencil class="size-4" />
                        Editar cadastro
                    </button>
                    <button
                        v-if="pode('visitantes.deletar')"
                        type="button"
                        class="inline-flex items-center gap-2 text-sm font-medium text-destructive"
                        @click="excluir"
                    >
                        <Trash2 class="size-4" />
                        Remover cadastro
                    </button>
                </div>
            </section>

            <section class="adm-card p-5">
                <p class="adm-eyebrow">Linha do tempo</p>
                <h2 class="adm-title mb-4 text-base">Visitas e contatos</h2>

                <ol class="flex flex-col gap-4">
                    <li
                        v-for="item in linha_do_tempo"
                        :key="item.chave"
                        class="border-l-2 border-border pl-4"
                    >
                        <p class="text-sm font-medium">{{ item.titulo }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ formatarData(item.data) }}
                            <template v-if="item.autor">
                                · {{ item.autor }}
                            </template>
                        </p>
                        <p
                            v-if="item.texto"
                            class="mt-1 text-sm whitespace-pre-line"
                        >
                            {{ item.texto }}
                        </p>
                        <p
                            v-if="item.proximo_contato_em"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            Próximo contato:
                            {{ formatarData(item.proximo_contato_em) }}
                        </p>
                    </li>
                    <li
                        v-if="linha_do_tempo.length === 0"
                        class="py-8 text-center text-[13px] text-muted-foreground"
                    >
                        Nada registrado ainda.
                    </li>
                </ol>
            </section>
        </div>
    </div>

    <Modal
        :open="modalVisita"
        title="Registrar visita"
        @close="modalVisita = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarVisita">
            <CampoData
                v-model="formVisita.data_visita"
                label="Data"
                :error="formVisita.errors.data_visita"
            />
            <CampoTexto
                v-model="formVisita.ocasiao"
                label="Ocasião"
                placeholder="Culto da noite, batismo..."
                :error="formVisita.errors.ocasiao"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="formVisita.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>

    <Modal
        :open="modalContato"
        title="Registrar contato"
        @close="modalContato = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvarContato">
            <CampoData
                v-model="formContato.data_contato"
                label="Data"
                :error="formContato.errors.data_contato"
            />
            <CampoSelect
                v-model="formContato.tipo"
                label="Como foi"
                :opcoes="opcoes.tipos_contato"
                :rotulo-vazio="null"
                :error="formContato.errors.tipo"
            />
            <CampoArea
                v-model="formContato.resultado"
                label="Como foi a conversa"
                :error="formContato.errors.resultado"
            />
            <CampoData
                v-model="formContato.proximo_contato_em"
                label="Próximo contato"
                :error="formContato.errors.proximo_contato_em"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="formContato.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>

    <Modal
        :open="modalEditar"
        title="Editar cadastro"
        max-width="2xl"
        @close="modalEditar = false"
    >
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="salvarEdicao">
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="formEditar.nome"
                    label="Nome"
                    :error="formEditar.errors.nome"
                />
            </div>
            <CampoSelect
                v-model="formEditar.sexo"
                label="Sexo"
                :opcoes="opcoes.sexos"
                :error="formEditar.errors.sexo"
            />
            <CampoData
                v-model="formEditar.data_nascimento"
                label="Nascimento"
                :error="formEditar.errors.data_nascimento"
            />
            <CampoTexto
                v-model="formEditar.celular"
                label="Celular"
                mascara="(##) #####-####"
                :error="formEditar.errors.celular"
            />
            <CampoTexto
                v-model="formEditar.email"
                label="E-mail"
                type="email"
                :error="formEditar.errors.email"
            />
            <CampoTexto
                v-model="formEditar.bairro"
                label="Bairro"
                :error="formEditar.errors.bairro"
            />
            <CampoTexto
                v-model="formEditar.cidade"
                label="Cidade"
                :error="formEditar.errors.cidade"
            />
            <CampoTexto
                v-model="formEditar.como_conheceu"
                label="Como conheceu"
                :error="formEditar.errors.como_conheceu"
            />
            <CampoTexto
                v-model="formEditar.igreja_de_origem"
                label="Igreja de origem"
                :error="formEditar.errors.igreja_de_origem"
            />
            <div class="sm:col-span-2">
                <CampoSelect
                    v-model="formEditar.convidado_por_membro_id"
                    label="Convidado por"
                    :opcoes="membros"
                    :error="formEditar.errors.convidado_por_membro_id"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoArea
                    v-model="formEditar.observacoes"
                    label="Observações"
                    :error="formEditar.errors.observacoes"
                />
            </div>
            <div class="sm:col-span-2">
                <CheckboxField
                    v-model="formEditar.aceita_contato"
                    label="Aceita receber contato da igreja"
                />
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                :disabled="formEditar.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>
</template>
