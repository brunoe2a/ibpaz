<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Mail, Pencil, Send, Square, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import * as campanhasRoutes from '@/routes/campanhas';

const props = defineProps<{
    campanha: {
        id: number;
        assunto: string;
        corpo: string;
        canal: string;
        status: string;
        status_rotulo: string;
        status_tom: string;
        agendada_para: string | null;
        pode_editar: boolean;
    };
    totais: Record<string, number>;
    resumo: {
        total: number;
        recebem: number;
        sem_contato: number;
        optout: number;
    } | null;
    dias_para_enviar: number | null;
    falhas: { id: number; nome: string; erro: string | null }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Campanhas', href: '/comunicacao/campanhas' },
            { title: 'Detalhes', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
const { confirmAction, confirmDelete } = useSwal();

const agendamento = useForm({ agendada_para: null as string | null });

const emAndamento = computed(() =>
    ['agendada', 'enviando'].includes(props.campanha.status),
);

const quadro = computed(() => [
    { rotulo: 'Enviados', valor: props.totais.enviado ?? 0 },
    { rotulo: 'Na fila', valor: props.totais.pendente ?? 0 },
    { rotulo: 'Falhas', valor: props.totais.falhou ?? 0 },
    { rotulo: 'Fora do envio', valor: props.totais.ignorado ?? 0 },
]);

function enviarTeste(): void {
    router.post(
        campanhasRoutes.teste.url(props.campanha.id),
        {},
        { preserveScroll: true },
    );
}

async function disparar(): Promise<void> {
    const quantos = props.resumo?.recebem ?? 0;
    const agendada = Boolean(agendamento.agendada_para);
    const confirmado = await confirmAction(
        agendada
            ? 'Agendar envio?'
            : `Enviar agora? Destinatários: ${quantos}.`,
        'Depois de iniciado, o envio só pode ser interrompido para quem ainda não recebeu.',
        agendada ? 'Agendar' : 'Enviar',
    );

    if (confirmado) {
        agendamento.post(campanhasRoutes.disparar.url(props.campanha.id), {
            preserveScroll: true,
        });
    }
}

async function interromper(): Promise<void> {
    const confirmado = await confirmAction(
        'Interromper a campanha?',
        'Quem ainda não recebeu não vai receber.',
        'Interromper',
    );

    if (confirmado) {
        router.post(
            campanhasRoutes.interromper.url(props.campanha.id),
            {},
            { preserveScroll: true },
        );
    }
}

function excluir(): void {
    void confirmDelete(
        'O rascunho será removido.',
        campanhasRoutes.destroy.url(props.campanha.id),
    );
}
</script>

<template>
    <Head :title="campanha.assunto" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="campanha.assunto"
            :eyebrow="
                campanha.canal === 'email'
                    ? 'Campanha de e-mail'
                    : 'Campanha de WhatsApp'
            "
        >
            <template #actions>
                <StatusTag :tone="campanha.status_tom">
                    {{ campanha.status_rotulo }}
                </StatusTag>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div v-for="item in quadro" :key="item.rotulo" class="adm-card p-4">
                <p class="adm-eyebrow">{{ item.rotulo }}</p>
                <p class="adm-title text-2xl">{{ item.valor }}</p>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[2fr_1fr]">
            <section class="adm-card p-5">
                <p class="adm-eyebrow mb-3">Mensagem</p>
                <!-- Sanitizado no servidor ao gravar (TextoRico). -->
                <p
                    v-if="campanha.canal === 'whatsapp'"
                    class="text-sm whitespace-pre-line"
                >
                    {{ campanha.corpo }}
                </p>
                <div v-else class="conteudo-rico" v-html="campanha.corpo" />
            </section>

            <section class="adm-card flex flex-col gap-3 p-5">
                <template v-if="campanha.pode_editar">
                    <p
                        v-if="resumo"
                        class="rounded-lg bg-secondary p-3 text-[13px]"
                    >
                        Recebem: {{ resumo.recebem }}. Sem contato:
                        {{ resumo.sem_contato }}. Pediram para não receber:
                        {{ resumo.optout }}.
                    </p>

                    <p
                        v-if="dias_para_enviar"
                        class="rounded-lg bg-secondary p-3 text-[13px]"
                    >
                        Para proteger o número, o WhatsApp sai aos poucos, das
                        8h às 20h. Previsão: {{ dias_para_enviar }} dia(s).
                    </p>

                    <button
                        v-if="campanha.canal === 'email'"
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                        @click="enviarTeste"
                    >
                        <Mail class="size-4" />
                        Enviar para mim
                    </button>

                    <Link
                        v-if="pode('comunicacao.editar')"
                        :href="campanhasRoutes.edit.url(campanha.id)"
                        class="inline-flex items-center justify-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                    >
                        <Pencil class="size-4" />
                        Editar
                    </Link>

                    <template v-if="pode('comunicacao.enviar')">
                        <div>
                            <label class="field-label"
                                >Agendar para (opcional)</label
                            >
                            <input
                                v-model="agendamento.agendada_para"
                                type="datetime-local"
                                class="field-input"
                            />
                            <p
                                v-if="agendamento.errors.agendada_para"
                                class="field-error"
                            >
                                {{ agendamento.errors.agendada_para }}
                            </p>
                        </div>

                        <button
                            type="button"
                            class="inline-flex items-center justify-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                            :disabled="agendamento.processing"
                            @click="disparar"
                        >
                            <Send class="size-4" />
                            {{
                                agendamento.agendada_para
                                    ? 'Agendar envio'
                                    : 'Enviar agora'
                            }}
                        </button>
                    </template>

                    <button
                        v-if="
                            campanha.status === 'rascunho' &&
                            pode('comunicacao.deletar')
                        "
                        type="button"
                        class="inline-flex items-center justify-center gap-2 text-sm font-medium text-destructive"
                        @click="excluir"
                    >
                        <Trash2 class="size-4" />
                        Remover rascunho
                    </button>
                </template>

                <button
                    v-if="emAndamento && pode('comunicacao.enviar')"
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium hover:bg-secondary"
                    @click="interromper"
                >
                    <Square class="size-4" />
                    Interromper envio
                </button>

                <div v-if="falhas.length > 0">
                    <p class="adm-eyebrow mb-2">Não receberam</p>
                    <ul class="flex flex-col gap-1 text-[13px]">
                        <li v-for="falha in falhas" :key="falha.id">
                            {{ falha.nome }}
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </div>
</template>
