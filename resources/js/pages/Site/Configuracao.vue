<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    Church,
    Copy,
    HandCoins,
    KeyRound,
    Network,
    Phone,
    Plus,
} from 'lucide-vue-next';
import { ref, watch } from 'vue';
import ArquivoField from '@/components/ArquivoField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import RadioField from '@/components/RadioField.vue';
import RichTextField from '@/components/RichTextField.vue';
import SecaoConfig from '@/components/SecaoConfig.vue';
import ListaDeItens from '@/components/site/ListaDeItens.vue';
import type { ItemDeLista } from '@/components/site/ListaDeItens.vue';
import SeletorDeCongregacaoDoSite from '@/components/site/SeletorDeCongregacaoDoSite.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { somenteDigitos } from '@/lib/mascaras';
import site from '@/routes/site';

type Configuracao = {
    apresentacao: string | null;
    missao: string | null;
    visao: string | null;
    valores: ItemDeLista[];
    notas: ItemDeLista[];
    whatsapp: string | null;
    instagram_url: string | null;
    facebook_url: string | null;
    youtube_url: string | null;
    grupo_whatsapp_url: string | null;
    mapa_url: string | null;
    latitude: string | null;
    longitude: string | null;
    pix_tipo: string | null;
    pix_chave: string | null;
    pix_recebedor: string | null;
    cnpj: string | null;
    pix_qr_url: string | null;
    pg_coordenacao_nome: string | null;
    pg_coordenacao_whatsapp: string | null;
    pg_texto: string | null;
};

type Token = {
    id: number;
    nome: string;
    created_at: string | null;
    ultimo_uso_em: string | null;
    revogado_em: string | null;
};

const props = defineProps<{
    congregacao_id: number;
    congregacoes: { id: number; nome: string; tipo: string }[];
    configuracao: Configuracao;
    podeGerenciarTokens: boolean;
    tokens: Token[] | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Site', href: '/site/configuracao' },
            { title: 'Configuração', href: '/site/configuracao' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError, toastSuccess, confirmAction } = useSwal();
const page = usePage();

// Barra de ferramentas enxuta: o site só mostra texto, listas e links. Imagem
// e vídeo ficam de fora para não inflar o HTML da apresentação.
const barraDaApresentacao = [
    ['bold', 'italic', 'underline'],
    [{ header: 2 }, { header: 3 }],
    [{ list: 'ordered' }, { list: 'bullet' }],
    ['link'],
    ['clean'],
];

const tiposDePix = [
    { value: 'email', label: 'E-mail' },
    { value: 'cnpj', label: 'CNPJ' },
    { value: 'telefone', label: 'Telefone' },
    { value: 'aleatoria', label: 'Chave aleatória' },
];

function valoresIniciais() {
    const c = props.configuracao;

    return {
        congregacao_id: props.congregacao_id,
        apresentacao: c.apresentacao,
        missao: c.missao ?? '',
        visao: c.visao ?? '',
        valores: c.valores.map((i) => ({ ...i })),
        notas: c.notas.map((i) => ({ ...i })),
        whatsapp: c.whatsapp ?? '',
        instagram_url: c.instagram_url ?? '',
        facebook_url: c.facebook_url ?? '',
        youtube_url: c.youtube_url ?? '',
        grupo_whatsapp_url: c.grupo_whatsapp_url ?? '',
        mapa_url: c.mapa_url ?? '',
        latitude: c.latitude ?? '',
        longitude: c.longitude ?? '',
        pix_tipo: c.pix_tipo ?? '',
        pix_chave: c.pix_chave ?? '',
        pix_recebedor: c.pix_recebedor ?? '',
        cnpj: c.cnpj ?? '',
        pix_qr_imagem: null as File | null,
        pg_coordenacao_nome: c.pg_coordenacao_nome ?? '',
        pg_coordenacao_whatsapp: c.pg_coordenacao_whatsapp ?? '',
        pg_texto: c.pg_texto ?? '',
    };
}

const form = useForm(valoresIniciais());

// Só a troca de congregação recomeça o formulário (e o editor, pelo `:key`).
// Gerar ou revogar token também devolve props novas, e isso não pode apagar
// o que a pessoa já digitou.
watch(
    () => props.congregacao_id,
    () => recomecar(),
);

function recomecar(): void {
    form.defaults(valoresIniciais());
    form.reset();
    form.clearErrors();
}

const erros = () => form.errors as Record<string, string>;

function salvar(): void {
    form.transform((dados) => ({
        ...dados,
        _method: 'put',
        whatsapp: somenteDigitos(dados.whatsapp),
        cnpj: somenteDigitos(dados.cnpj),
        pg_coordenacao_whatsapp: somenteDigitos(dados.pg_coordenacao_whatsapp),
    })).post(site.configuracao.update.url(), {
        forceFormData: true,
        preserveScroll: true,
        // Após salvar, o que veio do servidor passa a ser a base do formulário.
        onSuccess: () => recomecar(),
        onError: () =>
            toastError('Confira os campos destacados e salve de novo.'),
    });
}

// ----------------------------------------------------------------- Tokens

const modalNovoToken = ref(false);
const formToken = useForm({ nome: '' });

// O texto do token existe só aqui, na memória desta tela: some ao fechar o
// modal e nunca vai para storage, console ou URL.
const tokenGerado = ref<{ nome: string; texto: string } | null>(null);

watch(
    () =>
        (page.flash as { token_gerado?: { nome: string; texto: string } })
            .token_gerado,
    (novo) => {
        if (novo) {
            tokenGerado.value = { nome: novo.nome, texto: novo.texto };
        }
    },
);

function gerarToken(): void {
    formToken.post(site.tokens.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            modalNovoToken.value = false;
            formToken.reset();
        },
        onError: () => toastError('Não foi possível gerar o token.'),
    });
}

async function copiarToken(): Promise<void> {
    if (!tokenGerado.value) {
        return;
    }

    try {
        await navigator.clipboard.writeText(tokenGerado.value.texto);
        toastSuccess('Token copiado.');
    } catch {
        toastError('Não foi possível copiar. Selecione o texto e copie.');
    }
}

async function revogar(token: Token): Promise<void> {
    const ok = await confirmAction(
        'Revogar este token?',
        `O site que usa "${token.nome}" perde o acesso na hora. Isso não pode ser desfeito.`,
        'Sim, revogar',
    );

    if (!ok) {
        return;
    }

    router.post(
        site.tokens.revogar.url(token.id),
        {},
        {
            preserveScroll: true,
            onError: () => toastError('Não foi possível revogar o token.'),
        },
    );
}

function dataHora(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('pt-BR', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}
</script>

<template>
    <Head title="Configuração do site" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Configu"
            title-accent="ração do site"
            description="Os textos, contatos e dados de doação que o site da igreja lê daqui."
        />

        <SeletorDeCongregacaoDoSite
            :congregacao-id="congregacao_id"
            :congregacoes="congregacoes"
            :url-de="
                (id) =>
                    site.configuracao.edit.url({ query: { congregacao: id } })
            "
        />

        <form class="flex flex-col gap-6" @submit.prevent="salvar">
            <SecaoConfig
                title="Quem somos"
                description="A apresentação da igreja, a missão, a visão e os valores."
                :icon="Church"
            >
                <div class="flex flex-col gap-5">
                    <RichTextField
                        :key="congregacao_id"
                        v-model="form.apresentacao"
                        label="Apresentação"
                        :toolbar="barraDaApresentacao"
                        :error="form.errors.apresentacao"
                    />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoArea
                            v-model="form.missao"
                            label="Missão"
                            :linhas="4"
                            :error="form.errors.missao"
                        />
                        <CampoArea
                            v-model="form.visao"
                            label="Visão"
                            :linhas="4"
                            :error="form.errors.visao"
                        />
                    </div>
                    <div>
                        <label class="field-label">Valores</label>
                        <div class="mt-1">
                            <ListaDeItens
                                v-model="form.valores"
                                prefixo="valores"
                                :erros="erros()"
                                rotulo-adicionar="Adicionar valor"
                                vazio="Nenhum valor cadastrado."
                            />
                        </div>
                        <InputError :message="form.errors.valores" />
                    </div>
                </div>
            </SecaoConfig>

            <SecaoConfig
                title="Notas da programação"
                description="Avisos fixos que aparecem junto dos horários, como estacionamento ou culto infantil."
                :icon="CalendarDays"
            >
                <ListaDeItens
                    v-model="form.notas"
                    prefixo="notas"
                    :erros="erros()"
                    rotulo-adicionar="Adicionar nota"
                    vazio="Nenhuma nota cadastrada."
                />
                <InputError :message="form.errors.notas" />
            </SecaoConfig>

            <SecaoConfig
                title="Contatos e redes"
                description="Como as pessoas falam com a igreja e onde ela fica."
                :icon="Phone"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <CampoTexto
                        v-model="form.whatsapp"
                        label="WhatsApp"
                        placeholder="5565999998888"
                        dica="Só números, com DDD."
                        :error="form.errors.whatsapp"
                    />
                    <CampoTexto
                        v-model="form.grupo_whatsapp_url"
                        label="Link do grupo de WhatsApp"
                        placeholder="https://chat.whatsapp.com/..."
                        :error="form.errors.grupo_whatsapp_url"
                    />
                    <CampoTexto
                        v-model="form.instagram_url"
                        label="Link do Instagram"
                        placeholder="https://instagram.com/..."
                        :error="form.errors.instagram_url"
                    />
                    <CampoTexto
                        v-model="form.facebook_url"
                        label="Link do Facebook"
                        placeholder="https://facebook.com/..."
                        :error="form.errors.facebook_url"
                    />
                    <CampoTexto
                        v-model="form.youtube_url"
                        label="Link do YouTube"
                        placeholder="https://youtube.com/..."
                        :error="form.errors.youtube_url"
                    />
                    <CampoTexto
                        v-model="form.mapa_url"
                        label="Link do mapa"
                        placeholder="https://maps.google.com/..."
                        :error="form.errors.mapa_url"
                    />
                    <CampoTexto
                        v-model="form.latitude"
                        label="Latitude"
                        placeholder="-15.601411"
                        :error="form.errors.latitude"
                    />
                    <CampoTexto
                        v-model="form.longitude"
                        label="Longitude"
                        placeholder="-56.097892"
                        :error="form.errors.longitude"
                    />
                </div>
            </SecaoConfig>

            <SecaoConfig
                title="Doação"
                description="Os dados do PIX que o site mostra para quem quer contribuir."
                :icon="HandCoins"
            >
                <div class="flex flex-col gap-4">
                    <div>
                        <label class="field-label">Tipo da chave PIX</label>
                        <RadioField
                            v-model="form.pix_tipo"
                            class="mt-2"
                            :options="tiposDePix"
                            orientation="horizontal"
                            :error="form.errors.pix_tipo"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoTexto
                            v-model="form.pix_chave"
                            label="Chave PIX"
                            :error="form.errors.pix_chave"
                        />
                        <CampoTexto
                            v-model="form.pix_recebedor"
                            label="Nome do recebedor"
                            :error="form.errors.pix_recebedor"
                        />
                        <CampoTexto
                            v-model="form.cnpj"
                            label="CNPJ"
                            dica="Só os 14 números."
                            :error="form.errors.cnpj"
                        />
                    </div>
                    <div>
                        <label class="field-label">
                            QR code{{
                                configuracao.pix_qr_url
                                    ? ' (envie outro para trocar)'
                                    : ''
                            }}
                        </label>
                        <img
                            v-if="configuracao.pix_qr_url"
                            :src="configuracao.pix_qr_url"
                            alt="QR code atual do PIX"
                            class="mt-1 mb-2 size-36 rounded-[10px] border border-border bg-white object-contain p-1"
                        />
                        <ArquivoField
                            accept="image/*"
                            class="mt-1"
                            texto="Escolher imagem do QR code"
                            dica="PNG ou JPG de até 8 MB"
                            :selecionados="form.pix_qr_imagem"
                            @change="
                                form.pix_qr_imagem =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null
                            "
                        />
                        <InputError :message="form.errors.pix_qr_imagem" />
                    </div>
                </div>
            </SecaoConfig>

            <SecaoConfig
                title="Coordenação dos PGs"
                description="Quem as pessoas procuram para entrar num pequeno grupo."
                :icon="Network"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <CampoTexto
                        v-model="form.pg_coordenacao_nome"
                        label="Nome da coordenação"
                        :error="form.errors.pg_coordenacao_nome"
                    />
                    <CampoTexto
                        v-model="form.pg_coordenacao_whatsapp"
                        label="WhatsApp da coordenação"
                        dica="Só números, com DDD."
                        :error="form.errors.pg_coordenacao_whatsapp"
                    />
                    <div class="sm:col-span-2">
                        <CampoTexto
                            v-model="form.pg_texto"
                            label="Texto de convite"
                            placeholder="Venha conhecer um PG perto de você."
                            :error="form.errors.pg_texto"
                        />
                    </div>
                </div>
            </SecaoConfig>

            <div v-if="pode('site.editar')" class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-[10px] bg-primary px-6 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                >
                    Salvar configuração
                </button>
            </div>
        </form>

        <SecaoConfig
            v-if="podeGerenciarTokens && tokens !== null"
            title="Acesso da API"
            description="Cada site que lê estes dados usa um token. O token vale para todas as congregações."
            :icon="KeyRound"
        >
            <div class="mb-4 flex justify-end">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modalNovoToken = true"
                >
                    <Plus class="size-4" />
                    Gerar token
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Criado em</th>
                            <th>Último uso</th>
                            <th>Situação</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="token in tokens" :key="token.id">
                            <td class="font-medium">{{ token.nome }}</td>
                            <td class="text-[13px] whitespace-nowrap">
                                {{ dataHora(token.created_at) }}
                            </td>
                            <td class="text-[13px] whitespace-nowrap">
                                {{ dataHora(token.ultimo_uso_em) }}
                            </td>
                            <td>
                                <StatusTag
                                    :tone="
                                        token.revogado_em ? 'danger' : 'success'
                                    "
                                >
                                    {{
                                        token.revogado_em ? 'Revogado' : 'Ativo'
                                    }}
                                </StatusTag>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <button
                                    v-if="!token.revogado_em"
                                    type="button"
                                    class="text-[13px] font-medium text-destructive hover:underline"
                                    @click="revogar(token)"
                                >
                                    Revogar
                                </button>
                            </td>
                        </tr>
                        <tr v-if="tokens.length === 0">
                            <td
                                colspan="5"
                                class="py-10 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhum token gerado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </SecaoConfig>
    </div>

    <Modal
        :open="modalNovoToken"
        eyebrow="Acesso da API"
        title="Gerar token"
        @close="modalNovoToken = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="gerarToken">
            <CampoTexto
                v-model="formToken.nome"
                label="Nome do token"
                placeholder="Site institucional"
                dica="Serve para você lembrar qual site usa este token."
                :error="formToken.errors.nome"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="modalNovoToken = false"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="formToken.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="gerarToken"
            >
                Gerar token
            </button>
        </template>
    </Modal>

    <Modal
        :open="tokenGerado !== null"
        eyebrow="Acesso da API"
        title="Token gerado"
        @close="tokenGerado = null"
    >
        <div v-if="tokenGerado" class="flex flex-col gap-4">
            <p class="text-sm">
                Copie o token de
                <strong>{{ tokenGerado.nome }}</strong> agora. Por segurança,
                ele não aparece de novo depois que você fechar esta janela.
            </p>
            <code
                class="block rounded-[10px] border border-border bg-muted p-3 font-mono text-[13px] break-all select-all"
            >
                {{ tokenGerado.texto }}
            </code>
        </div>

        <template #footer>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-foreground transition-colors hover:bg-secondary"
                @click="copiarToken"
            >
                <Copy class="size-4" />
                Copiar
            </button>
            <button
                type="button"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                @click="tokenGerado = null"
            >
                Já copiei
            </button>
        </template>
    </Modal>
</template>
