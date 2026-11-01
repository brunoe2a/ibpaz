<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import PageHero from '@/components/PageHero.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { usePermissoes } from '@/composables/usePermissoes';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import ebd from '@/routes/ebd';

type Aula = {
    id: number;
    data: string;
    licao_numero: number | null;
    tema: string | null;
    presencas: Record<number, string>;
};

const props = defineProps<{
    classe: { id: number; nome: string };
    periodo: { id: number; nome: string; status: string };
    aulas: Aula[];
    alunos: { id: number; nome: string | null; desde: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Escola Dominical', href: '/ebd' },
            { title: 'Chamada', href: '#' },
        ],
    },
});

const { pode } = usePermissoes();
const { toastError } = useSwal();

const SIGLAS: Record<string, string> = {
    presente: 'P',
    falta: 'F',
    justificada: 'J',
};

const aulaAberta = ref<number | null>(
    props.aulas[props.aulas.length - 1]?.id ?? null,
);

const rascunho = reactive<Record<number, string>>({});

const aula = computed(() =>
    props.aulas.find((item) => item.id === aulaAberta.value),
);

const chamaveis = computed(() =>
    props.alunos.filter((aluno) => aluno.desde <= (aula.value?.data ?? '')),
);

function abrir(id: number): void {
    aulaAberta.value = id;

    for (const chave of Object.keys(rascunho)) {
        delete rascunho[Number(chave)];
    }

    Object.assign(rascunho, aula.value?.presencas ?? {});
}

if (aulaAberta.value) {
    abrir(aulaAberta.value);
}

function enviar(): void {
    if (!aula.value) {
        return;
    }

    router.post(
        ebd.aulas.chamada.url({ classe: props.classe.id, aula: aula.value.id }),
        { presencas: { ...rascunho } },
        {
            preserveScroll: true,
            onError: (erros) => toastError(Object.values(erros)[0]),
        },
    );
}
</script>

<template>
    <Head title="Chamada" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero :title="classe.nome" :eyebrow="periodo.nome" />

        <section class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Aluno</th>
                        <th v-for="item in aulas" :key="item.id">
                            <button type="button" @click="abrir(item.id)">
                                {{ formatarData(item.data).slice(0, 5) }}
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="aluno in alunos" :key="aluno.id">
                        <td class="font-medium">{{ aluno.nome }}</td>
                        <td v-for="item in aulas" :key="item.id">
                            {{ SIGLAS[item.presencas[aluno.id]] ?? '·' }}
                        </td>
                    </tr>
                    <tr v-if="aulas.length === 0">
                        <td class="py-10 text-center text-muted-foreground">
                            Registre uma aula na classe para fazer a chamada.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section v-if="aula" class="adm-card flex flex-col gap-3 p-5">
            <h2 class="adm-title text-sm">
                Chamada de {{ formatarData(aula.data) }}
            </h2>
            <div
                v-for="aluno in chamaveis"
                :key="aluno.id"
                class="flex items-center justify-between gap-3 text-sm"
            >
                <span>{{ aluno.nome }}</span>
                <div class="w-40">
                    <SimpleSelect
                        :model-value="rascunho[aluno.id] ?? 'falta'"
                        :options="[
                            { value: 'presente', label: 'Presente' },
                            { value: 'falta', label: 'Falta' },
                            { value: 'justificada', label: 'Justificada' },
                        ]"
                        @update:model-value="
                            rascunho[aluno.id] = $event ?? 'falta'
                        "
                    />
                </div>
            </div>
            <button
                v-if="pode('ebd.editar')"
                type="button"
                class="self-end rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                @click="enviar"
            >
                Enviar chamada
            </button>
        </section>
    </div>
</template>
