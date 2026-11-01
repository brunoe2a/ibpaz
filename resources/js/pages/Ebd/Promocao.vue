<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useSwal } from '@/composables/useSwal';
import ebd from '@/routes/ebd';

const props = defineProps<{
    periodo: { id: number; nome: string };
    anterior: { id: number; nome: string } | null;
    alunos: {
        matricula_id: number;
        nome: string | null;
        idade: number | null;
        classe_atual: string | null;
        classe_sugerida_id: number | null;
        ja_promovido: boolean;
    }[];
    classes: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Escola Dominical', href: '/ebd' },
            { title: 'Promoção', href: '#' },
        ],
    },
});

const { confirmAction } = useSwal();

const destinos = reactive<Record<number, string>>(
    Object.fromEntries(
        props.alunos.map((a) => [
            a.matricula_id,
            a.classe_sugerida_id?.toString() ?? '',
        ]),
    ),
);

async function confirmar(): Promise<void> {
    const seguir = await confirmAction(
        'Gravar a promoção?',
        'Quem ficar sem classe não segue para o novo período.',
        'Gravar',
    );

    if (seguir && props.anterior) {
        router.post(ebd.periodos.promover.url(props.periodo.id), {
            anterior_id: props.anterior.id,
            destinos: { ...destinos },
        });
    }
}
</script>

<template>
    <Head title="Promoção" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Promoção para "
            :title-accent="periodo.nome"
            :description="
                anterior
                    ? `Alunos ativos em ${anterior.nome}. Nada é gravado até você confirmar.`
                    : 'Não há período anterior.'
            "
        />

        <section v-if="alunos.length > 0" class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Aluno</th>
                        <th>Idade</th>
                        <th>Classe atual</th>
                        <th>Vai para</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="aluno in alunos" :key="aluno.matricula_id">
                        <td class="font-medium">{{ aluno.nome }}</td>
                        <td>{{ aluno.idade ?? '—' }}</td>
                        <td>{{ aluno.classe_atual }}</td>
                        <td class="min-w-52">
                            <StatusTag v-if="aluno.ja_promovido" tone="success">
                                Já promovido
                            </StatusTag>
                            <SimpleSelect
                                v-else
                                :model-value="destinos[aluno.matricula_id]"
                                :options="classes"
                                allow-empty
                                empty-label="Não segue"
                                @update:model-value="
                                    destinos[aluno.matricula_id] = $event ?? ''
                                "
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <button
            v-if="alunos.length > 0"
            type="button"
            class="self-end rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
            @click="confirmar"
        >
            Gravar promoção
        </button>
    </div>
</template>
