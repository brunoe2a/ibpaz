<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import { useSwal } from '@/composables/useSwal';
import * as portalEbd from '@/routes/portal/ebd';

type Status = 'presente' | 'falta' | 'justificada';

const props = defineProps<{
    classe: { id: number; nome: string };
    hoje: string;
    aula: {
        id: number;
        licao_numero: number | null;
        tema: string | null;
        visitantes_qtd: number;
        biblias_qtd: number;
        revistas_qtd: number;
        oferta: string;
        presencas: Record<number, Status>;
    } | null;
    alunos: {
        id: number;
        nome: string | null;
        foto_url: string | null;
        percentual: number | null;
        orientacao_infantil: boolean;
    }[];
    aniversariantes: { nome: string | null; dia: string | undefined }[];
    precisam_de_contato: (string | null)[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Meu portal', href: '/portal' },
            { title: 'Minha classe', href: '#' },
        ],
    },
});

const { toastError } = useSwal();

const chave = computed(() => `ebd-chamada-${props.classe.id}-${props.hoje}`);

function lerRascunho(): Record<number, Status> {
    try {
        return JSON.parse(localStorage.getItem(chave.value) ?? '{}');
    } catch {
        return {};
    }
}

// Sinal ruim no domingo de manhã: o toque fica salvo até enviar.
const presencas = reactive<Record<number, Status>>({
    ...props.aula?.presencas,
    ...lerRascunho(),
});

watch(presencas, (atual) => {
    try {
        localStorage.setItem(chave.value, JSON.stringify(atual));
    } catch {
        // Navegador sem armazenamento: a chamada segue só em memória.
    }
});

const form = useForm({
    data_aula: props.hoje,
    licao_numero: props.aula?.licao_numero ?? null,
    tema: props.aula?.tema ?? '',
    visitantes_qtd: props.aula?.visitantes_qtd ?? 0,
    biblias_qtd: props.aula?.biblias_qtd ?? 0,
    revistas_qtd: props.aula?.revistas_qtd ?? 0,
    oferta: (props.aula?.oferta ?? 0) as number | string,
});

function marcar(id: number): void {
    const proximo: Record<Status, Status> = {
        falta: 'presente',
        presente: 'justificada',
        justificada: 'falta',
    };

    presencas[id] = proximo[presencas[id] ?? 'falta'];
}

const ROTULOS: Record<Status, string> = {
    presente: 'Presente',
    falta: 'Falta',
    justificada: 'Justificada',
};

const CORES: Record<Status, string> = {
    presente: 'bg-success-soft text-success-soft-foreground',
    falta: 'bg-secondary text-muted-foreground',
    justificada: 'bg-warning-soft text-warning-soft-foreground',
};

function enviar(): void {
    form.transform((dados) => ({ ...dados, presencas: { ...presencas } })).post(
        portalEbd.chamada.url(props.classe.id),
        {
            preserveScroll: true,
            onError: () =>
                toastError('Não foi possível enviar. Tente de novo.'),
            onSuccess: () => {
                try {
                    localStorage.removeItem(chave.value);
                } catch {
                    // Nada a limpar.
                }
            },
        },
    );
}

const matricula = useForm({ nome: '' });

function matricular(): void {
    matricula.post(portalEbd.matricular.url(props.classe.id), {
        preserveScroll: true,
        onSuccess: () => matricula.reset(),
    });
}
</script>

<template>
    <Head :title="classe.nome" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <h1 class="adm-title text-xl">{{ classe.nome }}</h1>

        <p
            v-if="precisam_de_contato.length > 0"
            class="rounded-[10px] bg-warning-soft p-3 text-sm text-warning-soft-foreground"
        >
            Precisa de contato: {{ precisam_de_contato.join(', ') }}
        </p>

        <section class="flex flex-col gap-2">
            <button
                v-for="aluno in alunos"
                :key="aluno.id"
                type="button"
                class="adm-card flex items-center justify-between gap-3 p-4 text-left"
                @click="marcar(aluno.id)"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <img
                        v-if="aluno.foto_url"
                        :src="aluno.foto_url"
                        alt=""
                        class="size-10 rounded-full object-cover"
                    />
                    <span class="min-w-0">
                        <span class="block truncate font-medium">
                            {{ aluno.nome }}
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            {{
                                aluno.percentual === null
                                    ? 'Sem aula ainda'
                                    : `${aluno.percentual}%`
                            }}
                            <template v-if="aluno.orientacao_infantil">
                                · Ver orientação com o departamento infantil
                            </template>
                        </span>
                    </span>
                </span>
                <span
                    class="shrink-0 rounded-[10px] px-3 py-2 text-sm font-medium"
                    :class="CORES[presencas[aluno.id] ?? 'falta']"
                >
                    {{ ROTULOS[presencas[aluno.id] ?? 'falta'] }}
                </span>
            </button>
        </section>

        <form class="adm-card flex flex-col gap-3 p-4" @submit.prevent="enviar">
            <CampoTexto v-model="form.tema" label="Tema da aula" />
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="field-label">Lição</label>
                    <input
                        v-model.number="form.licao_numero"
                        type="number"
                        min="1"
                        class="field-input"
                    />
                </div>
                <div>
                    <label class="field-label">Visitantes</label>
                    <input
                        v-model.number="form.visitantes_qtd"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                </div>
                <div>
                    <label class="field-label">Bíblias</label>
                    <input
                        v-model.number="form.biblias_qtd"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                </div>
                <div>
                    <label class="field-label">Revistas</label>
                    <input
                        v-model.number="form.revistas_qtd"
                        type="number"
                        min="0"
                        class="field-input"
                    />
                </div>
            </div>
            <div>
                <label class="field-label">Oferta</label>
                <MoneyInput v-model="form.oferta" />
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-4 text-base font-semibold text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Enviar chamada
            </button>
        </form>

        <form
            class="adm-card flex flex-col gap-2 p-4"
            @submit.prevent="matricular"
        >
            <CampoTexto
                v-model="matricula.nome"
                label="Matricular aluno novo (nome completo)"
            />
            <InputError :message="matricula.errors.nome" />
            <button
                type="submit"
                class="self-end rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
            >
                Matricular
            </button>
        </form>

        <section
            v-if="aniversariantes.length > 0"
            class="adm-card flex flex-col gap-1 p-4 text-sm"
        >
            <h2 class="adm-title text-sm">Aniversariantes do mês</h2>
            <p v-for="pessoa in aniversariantes" :key="pessoa.nome ?? ''">
                {{ pessoa.dia }} · {{ pessoa.nome }}
            </p>
        </section>
    </div>
</template>
