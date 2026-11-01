<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Camera,
    CameraOff,
    CheckCircle2,
    Printer,
    Search,
    TriangleAlert,
    XCircle,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import Abas from '@/components/Abas.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useLeitorDeQr } from '@/composables/useLeitorDeQr';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import infantil from '@/routes/infantil';

type Opcao = { value: string; label: string };

type Achado = {
    id: number;
    nome: string;
    idade: number | null;
    alerta: string | null;
    completa: boolean;
    ja_entrou: boolean;
    sala_id: number | null;
    sala_nome: string | null;
    sala_cheia: boolean;
    responsaveis: Opcao[];
};

type Presente = {
    id: number;
    crianca: string;
    sala: string | null;
    responsaveis: Opcao[];
};

type Etiqueta = { nome: string; sala: string; codigo: string; pdf: string };

type Veredito = {
    veredito: 'liberado' | 'recusado';
    titulo: string;
    detalhe: string | null;
};

const props = defineProps<{
    sessao: { id: number; congregacao_id: number; presentes: Presente[] };
    busca: string;
    achados: Achado[];
    salas: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Infantil', href: '/infantil' },
            { title: 'Entrada e saída', href: '#' },
        ],
    },
});

const page = usePage();
const { pode } = usePermissoes();
const { confirmAction, toastError } = useSwal();

const aba = ref('entrada');
const termo = ref(props.busca);
const salaEscolhida = ref<Record<number, string | null>>({});
const etiqueta = ref<Etiqueta | null>(null);
const veredito = ref<Veredito | null>(null);
const emSaida = ref<Presente | null>(null);
const emExcepcional = ref<Presente | null>(null);
const aguardandoQr = ref(false);
const cadastrando = ref(false);

const urlDaTela = computed(() => infantil.checkin.url(props.sessao.id));

const { video, lendo, erro, ligar, desligar } = useLeitorDeQr(aoLer);

function buscar(): void {
    router.get(
        urlDaTela.value,
        { busca: termo.value },
        { preserveState: true },
    );
}

function aoLer(codigo: string): void {
    desligar();

    if (aguardandoQr.value) {
        aguardandoQr.value = false;
        retirar({ qr: codigo });

        return;
    }

    router.post(
        infantil.sessoes.ler.url(props.sessao.id),
        { codigo },
        { preserveScroll: true },
    );
}

async function entrar(crianca: Achado): Promise<void> {
    const sala = salaEscolhida.value[crianca.id] ?? crianca.sala_id?.toString();

    if (!sala) {
        toastError('Escolha a sala.');

        return;
    }

    if (crianca.sala_cheia) {
        const seguir = await confirmAction(
            'Sala cheia',
            `${crianca.sala_nome} chegou à capacidade. Colocar mesmo assim?`,
            'Colocar',
        );

        if (!seguir) {
            return;
        }
    }

    let atendimentoDoDia = false;

    if (!crianca.completa) {
        atendimentoDoDia = await confirmAction(
            'Sem autorização de responsável',
            'Pode entrar só como atendimento de hoje. Peça ao responsável para autorizar pelo portal ou na secretaria.',
            'Atender hoje',
        );

        if (!atendimentoDoDia) {
            return;
        }
    }

    router.post(
        infantil.checkins.store.url(props.sessao.id),
        {
            crianca_id: crianca.id,
            sala_id: sala,
            responsavel_id: crianca.responsaveis[0]?.value ?? null,
            atendimento_do_dia: atendimentoDoDia,
        },
        {
            preserveScroll: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
        },
    );
}

watch(
    () => (page.flash as { etiqueta?: Etiqueta }).etiqueta,
    (nova) => {
        if (nova) {
            etiqueta.value = nova;
        }
    },
);

watch(
    () => (page.flash as { infantil?: Veredito }).infantil,
    (novo) => {
        if (!novo) {
            return;
        }

        veredito.value = novo;
        navigator.vibrate?.(
            novo.veredito === 'liberado' ? [120] : [300, 100, 300],
        );

        if (novo.veredito === 'liberado') {
            emSaida.value = null;
            formSaida.reset();
        }
    },
);

function imprimir(): void {
    if (!etiqueta.value) {
        return;
    }

    const bytes = Uint8Array.from(atob(etiqueta.value.pdf), (c) =>
        c.charCodeAt(0),
    );

    window.open(
        URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' })),
    );
}

const formSaida = useForm({
    codigo: '',
    responsavel_id: null as string | null,
});

function lerQrDaSaida(): void {
    aguardandoQr.value = true;
    void ligar();
}

const novaCrianca = useForm({
    congregacao_id: props.sessao.congregacao_id,
    nome: '',
    data_nascimento: null as string | null,
    responsavel_nome: '',
    responsavel_telefone: '',
});

function cadastrar(): void {
    novaCrianca.post(infantil.criancas.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            termo.value = novaCrianca.nome;
            cadastrando.value = false;
            novaCrianca.reset();
            buscar();
        },
    });
}

function retirar(extra: { qr?: string } = {}): void {
    if (!emSaida.value) {
        return;
    }

    // O leitor USB digita o QR no campo do código.
    const digitado = formSaida.codigo.trim();

    if (digitado.startsWith('IBK1.')) {
        extra = { qr: digitado };
    }

    router.post(
        infantil.checkins.retirar.url({
            sessao: props.sessao.id,
            checkin: emSaida.value.id,
        }),
        {
            ...(extra.qr
                ? { qr: extra.qr }
                : {
                      codigo: formSaida.codigo,
                      responsavel_id: formSaida.responsavel_id,
                  }),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
        },
    );
}

const formExcepcional = useForm({
    motivo: '',
    email: '',
    senha: '',
    responsavel_id: null as string | null,
});

function excepcional(): void {
    if (emExcepcional.value) {
        formExcepcional.post(
            infantil.checkins.excepcional.url({
                sessao: props.sessao.id,
                checkin: emExcepcional.value.id,
            }),
            {
                preserveScroll: true,
                onError: (erros) => toastError(Object.values(erros)[0]),
                onSuccess: () => {
                    emExcepcional.value = null;
                    formExcepcional.reset();
                },
            },
        );
    }
}

function fecharVeredito(): void {
    veredito.value = null;
}
</script>

<template>
    <Head title="Entrada e saída" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHero title="Entrada e " title-accent="saída" />

        <Abas
            v-model="aba"
            :abas="[
                { id: 'entrada', rotulo: 'Entrada' },
                { id: 'saida', rotulo: 'Saída' },
            ]"
        />

        <section class="adm-card flex flex-col gap-3 p-4">
            <video
                v-show="lendo"
                ref="video"
                class="aspect-video w-full rounded-[10px] bg-black object-cover"
                muted
                playsinline
            />
            <button
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-[10px] border border-border px-4 py-3 text-sm font-medium"
                @click="lendo ? desligar() : ligar()"
            >
                <CameraOff v-if="lendo" class="size-5" />
                <Camera v-else class="size-5" />
                {{ lendo ? 'Desligar câmera' : 'Ler QR do responsável' }}
            </button>
            <p v-if="erro" class="text-sm text-destructive">{{ erro }}</p>
        </section>

        <template v-if="aba === 'entrada'">
            <form class="flex gap-2" @submit.prevent="buscar">
                <input
                    v-model="termo"
                    type="search"
                    placeholder="Nome da criança ou do responsável"
                    class="field-input flex-1"
                />
                <button
                    type="submit"
                    class="rounded-[10px] bg-primary px-4 text-primary-foreground"
                    aria-label="Buscar"
                >
                    <Search class="size-5" />
                </button>
            </form>

            <article
                v-for="crianca in achados"
                :key="crianca.id"
                class="adm-card flex flex-col gap-3 p-4"
            >
                <div>
                    <p class="text-lg font-semibold">{{ crianca.nome }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ crianca.idade }} anos ·
                        {{
                            crianca.responsaveis
                                .map((r) => r.label)
                                .join(', ') || 'Sem responsável'
                        }}
                    </p>
                </div>

                <p
                    v-if="crianca.alerta"
                    class="flex items-start gap-2 rounded-[10px] bg-danger-soft p-3 text-base font-semibold text-danger-soft-foreground"
                >
                    <TriangleAlert class="mt-0.5 size-5 shrink-0" />
                    {{ crianca.alerta }}
                </p>

                <p v-if="crianca.ja_entrou" class="text-sm font-medium">
                    Já passou pelo check-in hoje.
                </p>

                <template v-else>
                    <SimpleSelect
                        :model-value="
                            salaEscolhida[crianca.id] ??
                            crianca.sala_id?.toString() ??
                            ''
                        "
                        :options="salas"
                        placeholder="Escolha a sala"
                        @update:model-value="salaEscolhida[crianca.id] = $event"
                    />
                    <p
                        v-if="crianca.sala_cheia"
                        class="text-sm font-medium text-warning"
                    >
                        {{ crianca.sala_nome }} está cheia.
                    </p>
                    <button
                        v-if="pode('infantil.cadastrar')"
                        type="button"
                        class="rounded-[10px] bg-primary px-4 py-4 text-base font-semibold text-primary-foreground"
                        @click="entrar(crianca)"
                    >
                        Fazer check-in
                    </button>
                </template>
            </article>

            <p
                v-if="busca && achados.length === 0"
                class="text-center text-sm text-muted-foreground"
            >
                Ninguém encontrado.
            </p>

            <button
                v-if="pode('infantil.cadastrar')"
                type="button"
                class="text-sm font-medium text-primary"
                @click="cadastrando = true"
            >
                Criança nova? Fazer cadastro mínimo
            </button>
        </template>

        <template v-else>
            <button
                v-for="presente in sessao.presentes"
                :key="presente.id"
                type="button"
                class="adm-card flex items-center justify-between gap-3 p-4 text-left"
                @click="emSaida = presente"
            >
                <span class="text-base font-semibold">
                    {{ presente.crianca }}
                </span>
                <span class="text-sm text-muted-foreground">
                    {{ presente.sala }}
                </span>
            </button>
            <p
                v-if="sessao.presentes.length === 0"
                class="text-center text-sm text-muted-foreground"
            >
                Nenhuma criança na sala.
            </p>
        </template>
    </div>

    <Modal
        :open="etiqueta !== null"
        title="Código de retirada"
        @close="etiqueta = null"
    >
        <div v-if="etiqueta" class="flex flex-col items-center gap-4">
            <p class="text-sm text-muted-foreground">
                {{ etiqueta.nome }}, {{ etiqueta.sala }}. Este código aparece só
                agora.
            </p>
            <p class="font-mono text-5xl font-bold tracking-[0.3em]">
                {{ etiqueta.codigo }}
            </p>
            <button
                type="button"
                class="inline-flex w-full items-center justify-center gap-2 rounded-[10px] bg-primary px-4 py-3 text-sm font-medium text-primary-foreground"
                @click="imprimir"
            >
                <Printer class="size-5" />
                Imprimir etiqueta
            </button>
        </div>
    </Modal>

    <Modal
        :open="cadastrando"
        title="Cadastro mínimo"
        @close="cadastrando = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="cadastrar">
            <CampoTexto
                v-model="novaCrianca.nome"
                label="Nome da criança"
                :error="novaCrianca.errors.nome"
            />
            <CampoData
                v-model="novaCrianca.data_nascimento"
                label="Nascimento"
                :error="novaCrianca.errors.data_nascimento"
            />
            <CampoTexto
                v-model="novaCrianca.responsavel_nome"
                label="Responsável"
                :error="novaCrianca.errors.responsavel_nome"
            />
            <CampoTexto
                v-model="novaCrianca.responsavel_telefone"
                label="Telefone"
                :error="novaCrianca.errors.responsavel_telefone"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-3 text-sm font-medium text-primary-foreground"
                :disabled="novaCrianca.processing"
            >
                Cadastrar
            </button>
        </form>
    </Modal>

    <Modal
        :open="emSaida !== null && !aguardandoQr"
        title="Retirada"
        :eyebrow="emSaida?.crianca"
        @close="emSaida = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="retirar()">
            <button
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-[10px] border border-border px-4 py-3 text-sm font-medium"
                @click="lerQrDaSaida"
            >
                <Camera class="size-5" />
                Ler QR do responsável
            </button>
            <p class="text-sm text-muted-foreground">
                Ou escolha quem está retirando e digite o código da etiqueta.
            </p>
            <CampoSelect
                v-model="formSaida.responsavel_id"
                label="Quem está retirando"
                :opcoes="emSaida?.responsaveis ?? []"
            />
            <CampoTexto
                v-model="formSaida.codigo"
                label="Código da etiqueta"
                autocomplete="off"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-3 text-sm font-medium text-primary-foreground"
            >
                Conferir
            </button>
            <button
                type="button"
                class="text-sm font-medium"
                @click="
                    emExcepcional = emSaida;
                    emSaida = null;
                "
            >
                Sem código: retirada excepcional
            </button>
        </form>
    </Modal>

    <Modal
        :open="emExcepcional !== null"
        title="Retirada excepcional"
        :eyebrow="emExcepcional?.crianca"
        @close="emExcepcional = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="excepcional">
            <p class="text-sm text-muted-foreground">
                Outra pessoa, com permissão, precisa confirmar aqui com o
                próprio login.
            </p>
            <CampoTexto
                v-model="formExcepcional.motivo"
                label="Motivo"
                :error="formExcepcional.errors.motivo"
            />
            <CampoSelect
                v-model="formExcepcional.responsavel_id"
                label="Quem está retirando"
                :opcoes="emExcepcional?.responsaveis ?? []"
                rotulo-vazio="Outra pessoa"
            />
            <CampoTexto
                v-model="formExcepcional.email"
                label="E-mail do segundo operador"
                autocomplete="off"
                :error="formExcepcional.errors.email"
            />
            <CampoTexto
                v-model="formExcepcional.senha"
                label="Senha do segundo operador"
                type="password"
                autocomplete="off"
                :error="formExcepcional.errors.senha"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-3 text-sm font-medium text-primary-foreground"
                :disabled="formExcepcional.processing"
            >
                Registrar retirada
            </button>
        </form>
    </Modal>

    <div
        v-if="veredito"
        class="fixed inset-0 z-50 flex flex-col items-center justify-center gap-4 p-6 text-center"
        :class="
            veredito.veredito === 'liberado'
                ? 'bg-success-soft text-success-soft-foreground'
                : 'bg-danger-soft text-danger-soft-foreground'
        "
        role="alert"
    >
        <CheckCircle2 v-if="veredito.veredito === 'liberado'" class="size-24" />
        <XCircle v-else class="size-24" />
        <p class="text-3xl font-bold">{{ veredito.titulo }}</p>
        <p class="text-lg">{{ veredito.detalhe }}</p>
        <button
            type="button"
            class="rounded-[10px] border border-current px-6 py-3 font-medium"
            @click="fecharVeredito"
        >
            Fechar
        </button>
    </div>
</template>
