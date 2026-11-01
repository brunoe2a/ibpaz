<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import RelatorioPgForm from '@/components/pg/RelatorioPgForm.vue';
import type {
    ParticipanteDoRelatorio,
    TemaDoRelatorio,
} from '@/components/pg/RelatorioPgForm.vue';
import { formatarData } from '@/lib/mascaras';
import * as portalPg from '@/routes/portal/pg';

const props = defineProps<{
    grupo: { id: number; nome: string };
    pode_lancar: boolean;
    hoje: string;
    sugestao_de_data: string;
    participantes: ParticipanteDoRelatorio[];
    temas: TemaDoRelatorio[];
    reunioes: {
        id: number;
        data: string;
        realizada: boolean;
        total: number;
        tema: string | null;
        pedidos_oracao: string | null;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Meu portal', href: '/portal' },
            { title: 'PG', href: '#' },
        ],
    },
});

const visitante = useForm({ nome: '', celular: '' });
const cadastrando = ref(false);

function cadastrar(): void {
    visitante.post(portalPg.visitantes.url(props.grupo.id), {
        preserveScroll: true,
        onSuccess: () => {
            visitante.reset();
            cadastrando.value = false;
        },
    });
}

function saida(id: number): void {
    router.post(
        portalPg.saida.url({ grupo: props.grupo.id, participante: id }),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="grupo.nome" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <h1 class="adm-title text-xl">{{ grupo.nome }}</h1>

        <RelatorioPgForm
            v-if="pode_lancar"
            :acao="portalPg.lancar.url(grupo.id)"
            :data="sugestao_de_data"
            :participantes="participantes"
            :temas="temas"
            texto-do-botao="Enviar relatório"
        >
            <template #participante="{ participante }">
                <button
                    type="button"
                    class="text-xs text-destructive"
                    @click="saida(participante.id)"
                >
                    Saiu
                </button>
            </template>
        </RelatorioPgForm>

        <section v-if="pode_lancar" class="adm-card flex flex-col gap-3 p-4">
            <button
                type="button"
                class="text-left text-sm font-medium text-primary"
                @click="cadastrando = !cadastrando"
            >
                Veio alguém novo? Cadastrar visitante
            </button>
            <form
                v-if="cadastrando"
                class="flex flex-col gap-3"
                @submit.prevent="cadastrar"
            >
                <CampoTexto
                    v-model="visitante.nome"
                    label="Nome"
                    :error="visitante.errors.nome"
                />
                <CampoTexto v-model="visitante.celular" label="Celular" />
                <button
                    type="submit"
                    class="rounded-[10px] border border-border px-3 py-2 text-sm font-medium"
                >
                    Cadastrar
                </button>
            </form>
        </section>

        <section class="adm-card flex flex-col gap-2 p-4 text-sm">
            <h2 class="adm-title text-sm">Relatórios</h2>
            <article v-for="reuniao in reunioes" :key="reuniao.id">
                <div class="flex justify-between gap-3">
                    <span>
                        {{ formatarData(reuniao.data) }} ·
                        {{ reuniao.realizada ? reuniao.tema : 'Não realizada' }}
                    </span>
                    <a
                        :href="
                            portalPg.pdf.url({
                                grupo: grupo.id,
                                reuniao: reuniao.id,
                            })
                        "
                        class="text-primary"
                    >
                        {{ reuniao.total }} · PDF
                    </a>
                </div>
                <p
                    v-if="reuniao.pedidos_oracao"
                    class="text-[13px] text-muted-foreground"
                >
                    {{ reuniao.pedidos_oracao }}
                </p>
            </article>
        </section>
    </div>
</template>
