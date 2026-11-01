<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import patrimonio from '@/routes/patrimonio';

type Item = {
    id: number;
    plaqueta: string | null;
    nome: string | null;
    bem_id: number;
    situacao: string;
    situacao_rotulo: string;
    esperado: string | null;
    encontrado: string | null;
};

const props = defineProps<{
    inventario: { id: number; nome: string; status: string };
    itens: Item[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Inventários', href: '/patrimonio/inventarios' },
            { title: 'Inventário', href: '#' },
        ],
    },
});

const { confirmAction } = useSwal();
const aberto = computed(() => props.inventario.status === 'aberto');
const pendentes = computed(
    () => props.itens.filter((item) => item.situacao === 'pendente').length,
);
const divergencias = computed(() =>
    props.itens.filter((item) =>
        ['outro_setor', 'nao_encontrado'].includes(item.situacao),
    ),
);
const marcados = ref<number[]>([]);

function alternar(id: number, marcado: boolean): void {
    marcados.value = marcado
        ? [...marcados.value, id]
        : marcados.value.filter((item) => item !== id);
}

async function concluir(): Promise<void> {
    const seguir = await confirmAction(
        'Concluir o inventário?',
        `${pendentes.value} bem(ns) sem conferência ficam como não encontrados. Nenhum será baixado.`,
        'Concluir',
    );

    if (seguir) {
        router.post(patrimonio.inventarios.concluir.url(props.inventario.id));
    }
}

function corrigir(): void {
    router.post(
        patrimonio.inventarios.setores.url(props.inventario.id),
        { itens: marcados.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                marcados.value = [];
            },
        },
    );
}
</script>

<template>
    <Head :title="inventario.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="inventario.nome"
            eyebrow="Inventário"
            :description="`${pendentes} de ${itens.length} sem conferência.`"
        >
            <template #actions>
                <!-- Link comum: a câmera depende do cabeçalho do primeiro documento. -->
                <a
                    v-if="aberto"
                    :href="
                        patrimonio.inventarios.conferencia.url(inventario.id)
                    "
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Conferir por QR
                </a>
                <button
                    v-if="aberto"
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                    @click="concluir"
                >
                    Concluir
                </button>
                <a
                    v-else
                    :href="
                        patrimonio.relatorios.url('divergencias', {
                            query: { inventario_id: inventario.id },
                        })
                    "
                    class="rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                >
                    Baixar divergências
                </a>
            </template>
        </PageHero>

        <section v-if="!aberto" class="adm-card flex flex-col gap-3 p-5">
            <p class="adm-eyebrow">Divergências</p>
            <div
                v-for="item in divergencias"
                :key="item.id"
                class="flex items-center gap-3 text-sm"
            >
                <CheckboxField
                    v-if="item.situacao === 'outro_setor'"
                    :model-value="marcados.includes(item.id)"
                    :label="`${item.plaqueta} ${item.nome}: ${item.esperado ?? 'sem setor'} para ${item.encontrado}`"
                    @update:model-value="alternar(item.id, $event)"
                />
                <span v-else>
                    {{ item.plaqueta }} {{ item.nome }}: não encontrado em
                    {{ item.esperado ?? 'nenhum setor' }}
                </span>
            </div>
            <p
                v-if="divergencias.length === 0"
                class="text-sm text-muted-foreground"
            >
                Nenhuma divergência.
            </p>
            <button
                v-if="marcados.length > 0"
                type="button"
                class="self-start rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                @click="corrigir"
            >
                Atualizar setor dos marcados
            </button>
        </section>

        <div class="adm-card overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Plaqueta</th>
                        <th>Bem</th>
                        <th>Setor esperado</th>
                        <th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in itens" :key="item.id">
                        <td class="font-mono text-xs">{{ item.plaqueta }}</td>
                        <td>{{ item.nome }}</td>
                        <td>{{ item.esperado ?? '—' }}</td>
                        <td>
                            <StatusTag
                                :tone="
                                    item.situacao === 'conferido'
                                        ? 'success'
                                        : item.situacao === 'pendente'
                                          ? 'neutral'
                                          : 'warning'
                                "
                            >
                                {{ item.situacao_rotulo }}
                            </StatusTag>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
