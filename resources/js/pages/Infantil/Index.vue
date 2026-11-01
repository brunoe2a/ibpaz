<script setup lang="ts">
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import { Baby, DoorOpen, LayoutGrid, Phone } from 'lucide-vue-next';
import { computed, watch } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import infantil from '@/routes/infantil';

type Presente = {
    id: number;
    crianca: string;
    sala: string | null;
    responsaveis: { value: string; label: string }[];
};

const props = defineProps<{
    hoje: string;
    congregacao_id: number | null;
    congregacoes: OpcaoCongregacao[];
    sessao: {
        id: number;
        data: string;
        total: number;
        presentes: Presente[];
        por_sala: {
            sala: string | null;
            presentes: number;
            capacidade: number | null;
        }[];
    } | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Infantil', href: '/infantil' }] },
});

const page = usePage();
const { pode, veTodasCongregacoes } = usePermissoes();
const { confirmAction, toastError, toastInfo } = useSwal();

usePoll(15000, { only: ['sessao'] });

const presentes = computed(() => props.sessao?.presentes.length ?? 0);

watch(
    () =>
        (
            page.flash as {
                chamado?: {
                    telefone: string | null;
                    nome: string | null;
                    whatsapp: boolean;
                };
            }
        ).chamado,
    (chamado) => {
        if (chamado) {
            toastInfo(
                `${chamado.nome ?? 'Responsável'}: ${chamado.telefone ?? 'sem telefone'}${chamado.whatsapp ? ' (WhatsApp enviado)' : ''}`,
            );
        }
    },
);

function abrir(): void {
    router.post(infantil.sessoes.abrir.url(), {
        congregacao_id: props.congregacao_id,
    });
}

async function encerrar(): Promise<void> {
    if (!props.sessao) {
        return;
    }

    const seguir = await confirmAction(
        'Encerrar a sessão?',
        'Só fecha com todas as crianças retiradas.',
        'Encerrar',
    );

    if (seguir) {
        router.post(
            infantil.sessoes.encerrar.url(props.sessao.id),
            {},
            { onError: (erros) => toastError(Object.values(erros)[0]) },
        );
    }
}

function chamar(presente: Presente): void {
    if (props.sessao) {
        router.post(
            infantil.checkins.chamar.url({
                sessao: props.sessao.id,
                checkin: presente.id,
            }),
            {},
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head title="Departamento infantil" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Kid's "
            title-accent="hoje"
            :description="formatarData(hoje)"
        >
            <template #actions>
                <!-- Link comum: a câmera só é liberada se a página nascer nesta rota. -->
                <a
                    v-if="sessao"
                    :href="infantil.checkin.url(sessao.id)"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Entrada e saída
                </a>
                <button
                    v-if="sessao && pode('infantil.cadastrar')"
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                    @click="encerrar"
                >
                    Encerrar
                </button>
                <button
                    v-if="!sessao && pode('infantil.cadastrar')"
                    type="button"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="abrir"
                >
                    Abrir sessão
                </button>
            </template>
        </PageHero>

        <div v-if="veTodasCongregacoes" class="max-w-xs">
            <CongregacaoSelect
                :model-value="congregacao_id"
                :congregacoes="congregacoes"
                @update:model-value="
                    router.get(infantil.index.url(), { congregacao_id: $event })
                "
            />
        </div>

        <template v-if="sessao">
            <div class="grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Presentes agora"
                    :value="String(presentes)"
                    :icon="Baby"
                    tone="primary"
                />
                <StatCard
                    label="Entraram hoje"
                    :value="String(sessao.total)"
                    :icon="DoorOpen"
                    tone="info"
                />
                <StatCard
                    label="Salas em uso"
                    :value="String(sessao.por_sala.length)"
                    :icon="LayoutGrid"
                    tone="success"
                />
            </div>

            <section
                v-if="sessao.por_sala.length > 0"
                class="adm-card flex flex-wrap gap-4 p-5 text-sm"
            >
                <span v-for="sala in sessao.por_sala" :key="sala.sala ?? ''">
                    <strong>{{ sala.sala }}</strong>
                    {{ sala.presentes
                    }}<template v-if="sala.capacidade">
                        de {{ sala.capacidade }}</template
                    >
                </span>
            </section>

            <section class="adm-card overflow-hidden">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Criança</th>
                            <th>Sala</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="presente in sessao.presentes"
                            :key="presente.id"
                        >
                            <td class="font-medium">{{ presente.crianca }}</td>
                            <td>{{ presente.sala }}</td>
                            <td class="text-right">
                                <button
                                    v-if="pode('infantil.cadastrar')"
                                    type="button"
                                    class="inline-flex items-center gap-2 text-sm font-medium text-primary"
                                    @click="chamar(presente)"
                                >
                                    <Phone class="size-4" />
                                    Chamar responsável
                                </button>
                            </td>
                        </tr>
                        <tr v-if="sessao.presentes.length === 0">
                            <td
                                colspan="3"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Nenhuma criança na sala agora.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </template>

        <section
            v-else
            class="adm-card p-10 text-center text-sm text-muted-foreground"
        >
            Nenhuma sessão aberta hoje.
        </section>
    </div>
</template>
