<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarDays,
    Percent,
    Plus,
    UsersRound,
} from 'lucide-vue-next';
import { ref } from 'vue';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import GraficoCard from '@/components/GraficoCard.vue';
import Modal from '@/components/Modal.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarMoeda } from '@/lib/mascaras';
import ebd from '@/routes/ebd';

type LinhaDoQuadro = {
    classe: string;
    matriculados: number;
    presentes: number;
    ausentes: number;
    visitantes: number;
    biblias: number;
    revistas: number;
    oferta: number;
    percentual: number | null;
};

const props = defineProps<{
    congregacao_id: number | null;
    congregacoes: OpcaoCongregacao[];
    periodo: { id: number; nome: string } | null;
    data: string;
    quadro: LinhaDoQuadro[];
    estatisticas: {
        matriculados: number;
        presentes: number;
        frequencia: number | null;
        classes: number;
    };
    grafico: { rotulos: string[]; valores: number[] };
    comparacao: { classe: string; frequencia: number | null }[];
    classes: {
        id: number;
        nome: string;
        idade_minima: number | null;
        idade_maxima: number | null;
        ordem: number;
        ativa: boolean;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Escola Dominical', href: '/ebd' }] },
});

const { pode, veTodasCongregacoes } = usePermissoes();
const { toastError } = useSwal();

const modal = ref(false);
const form = useForm({
    congregacao_id: props.congregacao_id,
    nome: '',
    idade_minima: null as number | null,
    idade_maxima: null as number | null,
    ordem: 0,
});

function salvar(): void {
    form.post(ebd.classes.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            modal.value = false;
            form.reset();
        },
    });
}

function navegar(mudanca: Record<string, string | number | null>): void {
    router.get(
        ebd.index.url(),
        { congregacao_id: props.congregacao_id, data: props.data, ...mudanca },
        { preserveScroll: true },
    );
}

function enviarOferta(): void {
    router.post(
        ebd.oferta.url(),
        { congregacao_id: props.congregacao_id, data_aula: props.data },
        {
            preserveScroll: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
        },
    );
}
</script>

<template>
    <Head title="Escola Dominical" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Escola "
            title-accent="Dominical"
            :description="periodo?.nome ?? 'Nenhum período ativo'"
        >
            <template #actions>
                <button
                    v-if="pode('ebd.cadastrar')"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                    @click="modal = true"
                >
                    <Plus class="size-4" />
                    Nova classe
                </button>
            </template>
        </PageHero>

        <div v-if="veTodasCongregacoes" class="max-w-xs">
            <CongregacaoSelect
                :model-value="congregacao_id"
                :congregacoes="congregacoes"
                @update:model-value="navegar({ congregacao_id: $event })"
            />
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Matriculados"
                :value="String(estatisticas.matriculados)"
                :icon="UsersRound"
                tone="primary"
            />
            <StatCard
                label="Presentes no domingo"
                :value="String(estatisticas.presentes)"
                :icon="CalendarDays"
                tone="success"
            />
            <StatCard
                label="Frequência do período"
                :value="
                    estatisticas.frequencia === null
                        ? 'Sem aula'
                        : `${estatisticas.frequencia}%`
                "
                :icon="Percent"
                tone="info"
            />
            <StatCard
                label="Classes"
                :value="String(estatisticas.classes)"
                :icon="BookOpen"
                tone="warning"
            />
        </div>

        <section class="adm-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <h2 class="adm-title text-sm">Quadro do domingo</h2>
                <div class="flex items-center gap-2">
                    <input
                        :value="data"
                        type="date"
                        class="field-input"
                        @change="
                            navegar({
                                data: ($event.target as HTMLInputElement).value,
                            })
                        "
                    />
                    <a
                        :href="
                            ebd.quadro.url({
                                query: { data, congregacao_id },
                            })
                        "
                        class="text-sm font-medium text-primary"
                    >
                        PDF
                    </a>
                    <button
                        v-if="pode('ebd.editar')"
                        type="button"
                        class="text-sm font-medium text-primary"
                        @click="enviarOferta"
                    >
                        Enviar oferta à tesouraria
                    </button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Classe</th>
                            <th>Matric.</th>
                            <th>Pres.</th>
                            <th>Aus.</th>
                            <th>Visit.</th>
                            <th>Bíblias</th>
                            <th>Revistas</th>
                            <th class="text-right">Oferta</th>
                            <th class="text-right">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="linha in quadro" :key="linha.classe">
                            <td class="font-medium">{{ linha.classe }}</td>
                            <td>{{ linha.matriculados }}</td>
                            <td>{{ linha.presentes }}</td>
                            <td>{{ linha.ausentes }}</td>
                            <td>{{ linha.visitantes }}</td>
                            <td>{{ linha.biblias }}</td>
                            <td>{{ linha.revistas }}</td>
                            <td class="text-right tabular-nums">
                                {{ formatarMoeda(linha.oferta) }}
                            </td>
                            <td class="text-right">
                                {{ linha.percentual ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <GraficoCard
                titulo="Frequência por período"
                tipo="barra"
                :rotulos="grafico.rotulos"
                :series="[{ nome: 'Frequência', valores: grafico.valores }]"
                :formatar-valor="(v: number) => `${v}%`"
            />

            <section class="adm-card flex flex-col gap-2 p-5">
                <h2 class="adm-title text-sm">Classes</h2>
                <Link
                    v-for="classe in classes"
                    :key="classe.id"
                    :href="ebd.classes.show.url(classe.id)"
                    class="flex justify-between gap-3 rounded-[10px] p-2 text-sm hover:bg-secondary"
                    :class="{ 'opacity-50': !classe.ativa }"
                >
                    <span class="font-medium">{{ classe.nome }}</span>
                    <span class="text-muted-foreground">
                        {{
                            comparacao.find((c) => c.classe === classe.nome)
                                ?.frequencia ?? '—'
                        }}%
                    </span>
                </Link>
            </section>
        </div>
    </div>

    <Modal :open="modal" title="Nova classe" @close="modal = false">
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="field-label">Idade mínima</label>
                    <input
                        v-model.number="form.idade_minima"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                </div>
                <div>
                    <label class="field-label">Idade máxima</label>
                    <input
                        v-model.number="form.idade_maxima"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                </div>
                <div>
                    <label class="field-label">Ordem</label>
                    <input
                        v-model.number="form.ordem"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                </div>
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Criar
            </button>
        </form>
    </Modal>
</template>
