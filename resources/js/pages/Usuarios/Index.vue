<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    KeyRound,
    Pencil,
    Plus,
    Power,
    Search,
    ShieldCheck,
    Trash2,
    UserCheck,
    UserX,
    UsersRound,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useFiltrosListagem } from '@/composables/useFiltrosListagem';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as usuariosRoutes from '@/routes/usuarios';

type Usuario = {
    id: number;
    name: string;
    email: string;
    ativo: boolean;
    foto_url: string | null;
    papel: string | null;
    papel_rotulo: string;
    congregacao_id: number | null;
    congregacao_nome: string | null;
    criado_em: string | null;
};

type Papel = { value: string; label: string };

const props = defineProps<{
    usuarios: {
        data: Usuario[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { busca: string; papel: string; status: string };
    papeis: Papel[];
    congregacoes: OpcaoCongregacao[];
    estatisticas: {
        total: number;
        ativos: number;
        inativos: number;
        administradores: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Usuários', href: '/usuarios' }],
    },
});

const { pode } = usePermissoes();
const {
    confirmDelete,
    confirmAction,
    toastError,
    alertInfo: alertaSenha,
} = useSwal();

const { filtros, carregando, limpar } = useFiltrosListagem(
    usuariosRoutes.index.url(),
    { ...props.filtros },
    { only: ['usuarios', 'filtros', 'estatisticas'] },
);

// -------------------------------------------------------------- Formulário
const modalAberto = ref(false);
const emEdicao = ref<Usuario | null>(null);
const previewFoto = ref<string | null>(null);

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    papel: 'secretaria',
    congregacao_id: null as number | null,
    ativo: true as boolean,
    foto: null as File | null,
    remover_foto: false as boolean,
    _method: 'post' as 'post' | 'put',
});

const tituloModal = computed(() =>
    emEdicao.value ? 'Editar usuário' : 'Novo usuário',
);

function abrirNovo(): void {
    emEdicao.value = null;
    previewFoto.value = null;
    form.reset();
    form.clearErrors();
    form._method = 'post';
    modalAberto.value = true;
}

function abrirEdicao(usuario: Usuario): void {
    emEdicao.value = usuario;
    previewFoto.value = usuario.foto_url;
    form.clearErrors();
    form.name = usuario.name;
    form.email = usuario.email;
    form.password = '';
    form.password_confirmation = '';
    form.papel = usuario.papel ?? 'secretaria';
    form.congregacao_id = usuario.congregacao_id;
    form.ativo = usuario.ativo;
    form.foto = null;
    form.remover_foto = false;
    form._method = 'put';
    modalAberto.value = true;
}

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
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            modalAberto.value = false;
            form.reset();
        },
        onError: () =>
            toastError('Confira os campos destacados e tente novamente.'),
    };

    if (emEdicao.value) {
        // `useForm.post` com `_method: put` — o PUT nativo do navegador nao
        // carrega multipart, e a foto precisa subir junto.
        form.post(usuariosRoutes.update.url(emEdicao.value.id), opcoes);
    } else {
        form.post(usuariosRoutes.store.url(), opcoes);
    }
}

// --------------------------------------------------------------- Ações
async function alternarStatus(usuario: Usuario): Promise<void> {
    const acao = usuario.ativo ? 'desativar' : 'ativar';

    const confirmado = await confirmAction(
        `Deseja ${acao} o acesso?`,
        `${usuario.name} ${usuario.ativo ? 'deixará de acessar o sistema' : 'voltará a acessar o sistema'}.`,
        `Sim, ${acao}`,
    );

    if (!confirmado) {
        return;
    }

    router.post(
        usuariosRoutes.status.url(usuario.id),
        {},
        { preserveScroll: true },
    );
}

async function redefinirSenha(usuario: Usuario): Promise<void> {
    const confirmado = await confirmAction(
        'Redefinir a senha?',
        `Uma senha temporária será gerada para ${usuario.name}. A senha atual deixará de funcionar imediatamente.`,
        'Gerar nova senha',
    );

    if (!confirmado) {
        return;
    }

    router.post(
        usuariosRoutes.redefinirSenha.url(usuario.id),
        {},
        { preserveScroll: true },
    );
}

function excluir(usuario: Usuario): void {
    void confirmDelete(
        `O usuário ${usuario.name} perderá o acesso ao sistema.`,
        usuariosRoutes.destroy.url(usuario.id),
        { preserveState: true },
    );
}

// A senha temporária chega por flash e é mostrada uma única vez: depois disso
// ela não existe em lugar nenhum além da anotação de quem a recebeu.
// (O flash `toast` genérico é tratado globalmente em lib/flashToast.ts.)
let pararDeOuvirFlash: (() => void) | undefined;

onMounted(() => {
    pararDeOuvirFlash = router.on('flash', (evento) => {
        const flash = (evento as CustomEvent).detail?.flash;
        const dados = flash?.senha_temporaria as
            { usuario: string; senha: string } | undefined;

        if (!dados) {
            return;
        }

        alertaSenha(
            `Senha temporária de ${dados.usuario}`,
            `${dados.senha} — anote agora, ela não será exibida novamente.`,
        );
    });
});

onUnmounted(() => pararDeOuvirFlash?.());
</script>

<template>
    <Head title="Usuários" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Usuários e "
            title-accent="perfis de acesso"
            description="Quem entra no sistema, com qual perfil e em qual congregação. Desativar preserva o histórico; excluir remove o acesso."
        >
            <template #actions>
                <button
                    v-if="pode('usuarios.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="abrirNovo"
                >
                    <Plus class="size-4" />
                    Novo usuário
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Total de usuários"
                :value="String(estatisticas.total)"
                :icon="UsersRound"
                tone="primary"
            />
            <StatCard
                label="Ativos"
                :value="String(estatisticas.ativos)"
                :icon="UserCheck"
                tone="success"
            />
            <StatCard
                label="Inativos"
                :value="String(estatisticas.inativos)"
                :icon="UserX"
                tone="warning"
            />
            <StatCard
                label="Administradores"
                :value="String(estatisticas.administradores)"
                :icon="ShieldCheck"
                tone="info"
            />
        </div>

        <section class="adm-card overflow-hidden">
            <!-- Filtros -->
            <div
                class="flex flex-col gap-3 border-b border-[color:var(--border-soft)] p-4 lg:flex-row lg:items-center"
            >
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filtros.busca"
                        type="search"
                        placeholder="Buscar por nome ou e-mail..."
                        class="field-input pl-9"
                    />
                </div>

                <select v-model="filtros.papel" class="field-input lg:w-52">
                    <option value="">Todos os perfis</option>
                    <option
                        v-for="papel in papeis"
                        :key="papel.value"
                        :value="papel.value"
                    >
                        {{ papel.label }}
                    </option>
                </select>

                <select v-model="filtros.status" class="field-input lg:w-40">
                    <option value="">Todos os status</option>
                    <option value="ativo">Ativos</option>
                    <option value="inativo">Inativos</option>
                </select>

                <button
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="limpar"
                >
                    Limpar
                </button>
            </div>

            <!-- Tabela -->
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Usuário</th>
                            <th>Perfil</th>
                            <th>Congregação</th>
                            <th>Status</th>
                            <th>Cadastrado</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="usuario in usuarios.data" :key="usuario.id">
                            <td>
                                <div class="flex items-center gap-3">
                                    <AvatarPessoa
                                        :nome="usuario.name"
                                        :url="usuario.foto_url"
                                    />
                                    <div class="flex min-w-0 flex-col">
                                        <span class="truncate font-medium">{{
                                            usuario.name
                                        }}</span>
                                        <span
                                            class="truncate text-[12px] text-muted-foreground"
                                            >{{ usuario.email }}</span
                                        >
                                    </div>
                                </div>
                            </td>
                            <td>
                                <StatusTag
                                    :tone="
                                        usuario.papel === 'administrador'
                                            ? 'purple'
                                            : usuario.papel === 'pastor'
                                              ? 'info'
                                              : 'neutral'
                                    "
                                >
                                    {{ usuario.papel_rotulo }}
                                </StatusTag>
                            </td>
                            <td class="text-muted-foreground">
                                {{ usuario.congregacao_nome ?? 'Todas' }}
                            </td>
                            <td>
                                <StatusTag
                                    :tone="usuario.ativo ? 'success' : 'danger'"
                                >
                                    {{ usuario.ativo ? 'Ativo' : 'Inativo' }}
                                </StatusTag>
                            </td>
                            <td class="text-muted-foreground">
                                {{ usuario.criado_em ?? '—' }}
                            </td>
                            <td>
                                <div
                                    class="flex items-center justify-end gap-1"
                                >
                                    <button
                                        v-if="pode('usuarios.editar')"
                                        type="button"
                                        title="Editar"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                                        @click="abrirEdicao(usuario)"
                                    >
                                        <Pencil class="size-4" />
                                    </button>
                                    <button
                                        v-if="pode('usuarios.editar')"
                                        type="button"
                                        :title="
                                            usuario.ativo
                                                ? 'Desativar'
                                                : 'Ativar'
                                        "
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                                        @click="alternarStatus(usuario)"
                                    >
                                        <Power class="size-4" />
                                    </button>
                                    <button
                                        v-if="pode('usuarios.editar')"
                                        type="button"
                                        title="Redefinir senha"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                                        @click="redefinirSenha(usuario)"
                                    >
                                        <KeyRound class="size-4" />
                                    </button>
                                    <button
                                        v-if="pode('usuarios.deletar')"
                                        type="button"
                                        title="Excluir"
                                        class="grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                                        @click="excluir(usuario)"
                                    >
                                        <Trash2 class="size-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="usuarios.data.length === 0">
                            <td colspan="6" class="py-14 text-center">
                                <UsersRound
                                    class="mx-auto mb-3 size-8 text-muted-foreground/40"
                                />
                                <p class="font-medium">
                                    Nenhum usuário encontrado
                                </p>
                                <p
                                    class="mt-1 text-[13px] text-muted-foreground"
                                >
                                    Ajuste a busca ou os filtros para ver outros
                                    resultados.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Paginacao
                :links="usuarios.links"
                :de="usuarios.from"
                :ate="usuarios.to"
                :total="usuarios.total"
            />

            <div
                v-if="carregando"
                class="border-t border-[color:var(--border-soft)] px-4 py-2 text-center font-mono text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
            >
                Carregando...
            </div>
        </section>
    </div>

    <!-- Modal de cadastro/edição -->
    <Modal
        :open="modalAberto"
        :title="tituloModal"
        eyebrow="Acesso ao sistema"
        max-width="lg"
        @close="modalAberto = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <div class="flex items-center gap-4">
                <AvatarPessoa
                    :nome="form.name || '?'"
                    :url="previewFoto"
                    :tamanho="56"
                />
                <div class="flex flex-col gap-1.5">
                    <label class="field-label">Foto (opcional)</label>
                    <div class="flex items-center gap-2">
                        <input
                            type="file"
                            accept="image/*"
                            class="text-[12px] text-muted-foreground file:mr-2 file:rounded-md file:border-0 file:bg-secondary file:px-2.5 file:py-1.5 file:text-[12px] file:font-medium file:text-foreground"
                            @change="selecionarFoto"
                        />
                        <button
                            v-if="previewFoto"
                            type="button"
                            class="text-[12px] font-medium text-destructive"
                            @click="removerFoto"
                        >
                            Remover
                        </button>
                    </div>
                    <InputError :message="form.errors.foto" />
                </div>
            </div>

            <div>
                <label class="field-label" for="usuario-nome">Nome</label>
                <input
                    id="usuario-nome"
                    v-model="form.name"
                    type="text"
                    class="field-input mt-1"
                    autocomplete="name"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div>
                <label class="field-label" for="usuario-email">E-mail</label>
                <input
                    id="usuario-email"
                    v-model="form.email"
                    type="email"
                    class="field-input mt-1"
                    autocomplete="email"
                />
                <InputError :message="form.errors.email" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="usuario-senha">
                        {{ emEdicao ? 'Nova senha (opcional)' : 'Senha' }}
                    </label>
                    <input
                        id="usuario-senha"
                        v-model="form.password"
                        type="password"
                        class="field-input mt-1"
                        autocomplete="new-password"
                    />
                    <InputError :message="form.errors.password" />
                </div>
                <div>
                    <label class="field-label" for="usuario-senha-confirmacao">
                        Confirmar senha
                    </label>
                    <input
                        id="usuario-senha-confirmacao"
                        v-model="form.password_confirmation"
                        type="password"
                        class="field-input mt-1"
                        autocomplete="new-password"
                    />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="usuario-papel">
                        Perfil de acesso
                    </label>
                    <select
                        id="usuario-papel"
                        v-model="form.papel"
                        class="field-input mt-1"
                    >
                        <option
                            v-for="papel in papeis"
                            :key="papel.value"
                            :value="papel.value"
                        >
                            {{ papel.label }}
                        </option>
                    </select>
                    <InputError :message="form.errors.papel" />
                </div>
                <div class="flex flex-col justify-end pb-1">
                    <label
                        class="flex cursor-pointer items-center gap-2.5 text-sm"
                    >
                        <input
                            v-model="form.ativo"
                            type="checkbox"
                            class="size-4 rounded border-border accent-[var(--primary)]"
                        />
                        Usuário ativo
                    </label>
                    <p class="mt-1 text-[12px] text-muted-foreground">
                        Inativos não conseguem entrar no sistema.
                    </p>
                </div>
            </div>

            <div>
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                    class="mt-1"
                    permitir-todas
                    rotulo-todas="Sem vínculo (vê todas)"
                    placeholder="Vincular a uma congregação..."
                />
                <p class="mt-1 text-[12px] text-muted-foreground">
                    Usuário vinculado vê apenas os dados da própria congregação
                    — administradores e pastores enxergam todas.
                </p>
                <InputError :message="form.errors.congregacao_id" />
            </div>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalAberto = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="form.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvar"
            >
                {{ form.processing ? 'Salvando...' : 'Salvar' }}
            </button>
        </template>
    </Modal>
</template>
