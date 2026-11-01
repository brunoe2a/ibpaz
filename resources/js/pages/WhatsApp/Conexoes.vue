<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Pencil,
    Plus,
    QrCode,
    RefreshCw,
    Send,
    Trash2,
    Unplug,
    Webhook,
} from 'lucide-vue-next';
import { onBeforeUnmount, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import RadioField from '@/components/RadioField.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as conexoesRoutes from '@/routes/whatsapp/conexoes';
import * as webhookRoutes from '@/routes/whatsapp/conexoes/webhook';

type Conexao = {
    id: number;
    nome: string;
    base_url: string;
    instancia: string;
    congregacao_id: number | null;
    estado: string;
    numero: string | null;
    padrao: boolean;
    ativa: boolean;
    estado_rotulo: string;
    estado_tom: string;
    webhook_configurado: boolean;
    webhook_url_esperada: string;
    ultimo_evento_em: string | null;
    ultima_verificacao_em: string | null;
    aguardando: number;
};

const props = defineProps<{
    conexoes: Conexao[];
    congregacoes: OpcaoCongregacao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Conexões do WhatsApp', href: '/whatsapp/conexoes' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmAction, confirmDelete, toastError } = useSwal();

const modalForm = ref(false);
const editando = ref<Conexao | null>(null);

const form = useForm({
    modo: 'existente',
    nome: '',
    base_url: '',
    api_key: '',
    instancia: '',
    congregacao_id: null as number | null,
    padrao: false,
    ativa: true,
});

function abrirForm(conexao: Conexao | null): void {
    editando.value = conexao;
    form.clearErrors();
    form.defaults({
        modo: 'existente',
        nome: conexao?.nome ?? '',
        base_url: conexao?.base_url ?? '',
        api_key: '',
        instancia: conexao?.instancia ?? '',
        congregacao_id: conexao?.congregacao_id ?? null,
        padrao: conexao?.padrao ?? props.conexoes.length === 0,
        ativa: conexao?.ativa ?? true,
    });
    form.reset();
    modalForm.value = true;
}

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modalForm.value = false;
        },
    };

    if (editando.value) {
        form.put(conexoesRoutes.update.url(editando.value.id), opcoes);

        return;
    }

    form.post(conexoesRoutes.store.url(), opcoes);
}

function postar(url: string): void {
    router.post(url, {}, { preserveScroll: true });
}

function cookieCsrf(): string {
    const valor = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1];

    return valor ? decodeURIComponent(valor) : '';
}

// ---------------------------------------------------------------- QR Code
const qr = ref<{ base64: string | null; pairingCode: string | null } | null>(
    null,
);
const conexaoDoQr = ref<Conexao | null>(null);
let consulta: ReturnType<typeof setInterval> | undefined;

function pararConsulta(): void {
    clearInterval(consulta);
}

function fecharQr(): void {
    pararConsulta();
    conexaoDoQr.value = null;
    qr.value = null;
    router.reload({ only: ['conexoes'] });
}

async function pedirQr(conexao: Conexao): Promise<void> {
    const resposta = await fetch(conexoesRoutes.qrCode.url(conexao.id), {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': cookieCsrf() },
    });

    if (!resposta.ok) {
        toastError('Não foi possível gerar o QR Code agora.');
        fecharQr();

        return;
    }

    qr.value = await resposta.json();
}

async function abrirQr(conexao: Conexao): Promise<void> {
    conexaoDoQr.value = conexao;
    await pedirQr(conexao);

    consulta = setInterval(async () => {
        const resposta = await fetch(conexoesRoutes.estado.url(conexao.id), {
            headers: { Accept: 'application/json' },
        });

        if (resposta.ok && (await resposta.json()).conectada) {
            fecharQr();
        }
    }, 3000);
}

onBeforeUnmount(pararConsulta);

// ---------------------------------------------------------------- Webhook
const conferencia = ref<
    Record<number, { situacao: string; atual: string; esperada: string }>
>({});

const ROTULO_WEBHOOK: Record<string, string> = {
    configurado: 'Configurado corretamente.',
    divergente: 'A Evolution está com outra URL ou faltam eventos.',
    ausente: 'Nenhum webhook configurado na Evolution.',
};

async function conferirWebhook(conexao: Conexao): Promise<void> {
    const resposta = await fetch(webhookRoutes.conferir.url(conexao.id), {
        headers: { Accept: 'application/json' },
    });

    if (!resposta.ok) {
        toastError('A Evolution não respondeu.');

        return;
    }

    conferencia.value[conexao.id] = await resposta.json();
}

// ---------------------------------------------------------------- Teste
const conexaoDoTeste = ref<Conexao | null>(null);
const formTeste = useForm({ telefone: '' });

function enviarTeste(): void {
    if (!conexaoDoTeste.value) {
        return;
    }

    formTeste.post(conexoesRoutes.teste.url(conexaoDoTeste.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            conexaoDoTeste.value = null;
            formTeste.reset();
        },
    });
}

async function desconectar(conexao: Conexao): Promise<void> {
    const confirmado = await confirmAction(
        'Desconectar o número?',
        'As mensagens ficam guardadas até conectar de novo.',
        'Desconectar',
    );

    if (confirmado) {
        postar(conexoesRoutes.desconectar.url(conexao.id));
    }
}

function remover(conexao: Conexao): void {
    void confirmDelete(
        `A conexão ${conexao.nome} sai do sistema. A instância continua na Evolution.`,
        conexoesRoutes.destroy.url(conexao.id),
        { preserveState: true },
    );
}

function dataHora(valor: string | null): string {
    return valor ? new Date(valor).toLocaleString('pt-BR') : 'nunca';
}
</script>

<template>
    <Head title="Conexões do WhatsApp" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Conexões do "
            title-accent="WhatsApp"
            description="Instâncias da Evolution API usadas pelas campanhas e pelos lembretes."
        >
            <template #actions>
                <button
                    v-if="pode('whatsapp.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrirForm(null)"
                >
                    <Plus class="size-4" />
                    Nova conexão
                </button>
            </template>
        </PageHero>

        <p
            v-if="conexoes.length === 0"
            class="adm-card py-12 text-center text-[13px] text-muted-foreground"
        >
            Nenhuma conexão cadastrada.
        </p>

        <div class="grid gap-5 xl:grid-cols-2">
            <section
                v-for="conexao in conexoes"
                :key="conexao.id"
                class="adm-card flex flex-col gap-4 p-5"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="adm-title text-base">
                            {{ conexao.nome }}
                            <span
                                v-if="conexao.padrao"
                                class="text-xs font-normal text-muted-foreground"
                            >
                                padrão
                            </span>
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ conexao.instancia }}
                        </p>
                    </div>
                    <StatusTag :tone="conexao.estado_tom">
                        {{ conexao.estado_rotulo }}
                    </StatusTag>
                </div>

                <dl class="grid gap-2 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="adm-eyebrow">Número</dt>
                        <dd>{{ conexao.numero ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Último evento</dt>
                        <dd>{{ dataHora(conexao.ultimo_evento_em) }}</dd>
                    </div>
                    <div>
                        <dt class="adm-eyebrow">Última verificação</dt>
                        <dd>{{ dataHora(conexao.ultima_verificacao_em) }}</dd>
                    </div>
                    <div v-if="conexao.aguardando > 0">
                        <dt class="adm-eyebrow">Guardadas</dt>
                        <dd>{{ conexao.aguardando }} mensagens</dd>
                    </div>
                </dl>

                <div class="rounded-lg bg-secondary p-3 text-[13px]">
                    <p class="adm-eyebrow mb-1">Webhook</p>
                    <p class="break-all">{{ conexao.webhook_url_esperada }}</p>
                    <p class="mt-1 text-muted-foreground">
                        {{
                            conferencia[conexao.id]
                                ? ROTULO_WEBHOOK[
                                      conferencia[conexao.id].situacao
                                  ]
                                : conexao.webhook_configurado
                                  ? 'Configurado pelo sistema.'
                                  : 'Ainda não configurado.'
                        }}
                    </p>
                    <p
                        v-if="
                            conferencia[conexao.id]?.situacao === 'divergente'
                        "
                        class="mt-1 break-all text-muted-foreground"
                    >
                        Na Evolution: {{ conferencia[conexao.id].atual }}
                    </p>
                    <div
                        v-if="pode('whatsapp.editar')"
                        class="mt-2 flex flex-wrap gap-3"
                    >
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 font-medium text-primary"
                            @click="
                                postar(webhookRoutes.configurar.url(conexao.id))
                            "
                        >
                            <Webhook class="size-4" />
                            Configurar webhook
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 font-medium text-primary"
                            @click="conferirWebhook(conexao)"
                        >
                            <CheckCircle2 class="size-4" />
                            Conferir
                        </button>
                    </div>
                </div>

                <div
                    v-if="pode('whatsapp.editar')"
                    class="flex flex-wrap gap-2 border-t border-border pt-4"
                >
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium hover:bg-secondary"
                        @click="
                            postar(conexoesRoutes.verificar.url(conexao.id))
                        "
                    >
                        <RefreshCw class="size-4" />
                        Verificar agora
                    </button>
                    <button
                        v-if="conexao.estado !== 'conectado'"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-3 py-2 text-sm font-medium text-primary-foreground"
                        @click="abrirQr(conexao)"
                    >
                        <QrCode class="size-4" />
                        Conectar
                    </button>
                    <template v-else>
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium hover:bg-secondary"
                            @click="conexaoDoTeste = conexao"
                        >
                            <Send class="size-4" />
                            Enviar teste
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-[10px] border border-border px-3 py-2 text-sm font-medium hover:bg-secondary"
                            @click="desconectar(conexao)"
                        >
                            <Unplug class="size-4" />
                            Desconectar
                        </button>
                    </template>
                    <button
                        type="button"
                        aria-label="Editar conexão"
                        class="inline-grid size-9 place-items-center rounded-[10px] hover:bg-secondary"
                        @click="abrirForm(conexao)"
                    >
                        <Pencil class="size-4" />
                    </button>
                    <button
                        v-if="pode('whatsapp.deletar')"
                        type="button"
                        aria-label="Remover conexão"
                        class="inline-grid size-9 place-items-center rounded-[10px] text-destructive hover:bg-secondary"
                        @click="remover(conexao)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </section>
        </div>
    </div>

    <Modal
        :open="modalForm"
        :title="editando ? 'Editar conexão' : 'Nova conexão'"
        @close="modalForm = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <RadioField
                v-if="!editando"
                v-model="form.modo"
                :options="[
                    {
                        value: 'existente',
                        label: 'Usar instância que já existe',
                    },
                    {
                        value: 'nova',
                        label: 'Criar instância nova na Evolution',
                    },
                ]"
            />
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                placeholder="Secretaria Sede"
                :error="form.errors.nome"
            />
            <CampoTexto
                v-model="form.base_url"
                label="URL da Evolution"
                placeholder="https://evolution.seudominio.com.br"
                :error="form.errors.base_url"
            />
            <CampoTexto
                v-model="form.api_key"
                label="Chave de API"
                type="password"
                autocomplete="off"
                :dica="
                    editando
                        ? 'Chave cadastrada. Só preencha para trocar.'
                        : undefined
                "
                :error="form.errors.api_key"
            />
            <CampoTexto
                v-model="form.instancia"
                label="Nome da instância"
                :error="form.errors.instancia"
            />
            <div>
                <label class="field-label">Congregação</label>
                <CongregacaoSelect
                    v-model="form.congregacao_id"
                    :congregacoes="congregacoes"
                    permitir-todas
                />
            </div>
            <CheckboxField
                v-model="form.padrao"
                label="Conexão padrão dos lembretes"
            />
            <CheckboxField v-model="form.ativa" label="Conexão ativa" />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>

    <Modal
        :open="conexaoDoQr !== null"
        title="Conectar o número"
        eyebrow="WhatsApp > Aparelhos conectados"
        @close="fecharQr"
    >
        <div class="flex flex-col items-center gap-3 text-center">
            <img
                v-if="qr?.base64"
                :src="qr.base64"
                alt="QR Code para conectar o WhatsApp"
                class="size-64 rounded-lg bg-white p-2"
            />
            <p v-else class="text-sm text-muted-foreground">
                Gerando o código...
            </p>
            <p v-if="qr?.pairingCode" class="text-sm">
                Código de pareamento: <strong>{{ qr.pairingCode }}</strong>
            </p>
            <button
                v-if="conexaoDoQr"
                type="button"
                class="text-sm font-medium text-primary"
                @click="pedirQr(conexaoDoQr)"
            >
                Gerar outro código
            </button>
        </div>
    </Modal>

    <Modal
        :open="conexaoDoTeste !== null"
        title="Enviar teste"
        @close="conexaoDoTeste = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="enviarTeste">
            <CampoTexto
                v-model="formTeste.telefone"
                label="Seu celular"
                mascara="(##) #####-####"
                :error="formTeste.errors.telefone"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
            >
                Enviar
            </button>
        </form>
    </Modal>
</template>
