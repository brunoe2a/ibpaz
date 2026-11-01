<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Baby, DoorOpen, LogIn, UsersRound } from 'lucide-vue-next';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { formatarData } from '@/lib/mascaras';
import infantil from '@/routes/infantil';

defineProps<{
    sala: {
        id: number;
        nome: string;
        idade_minima: number;
        idade_maxima: number;
        capacidade: number | null;
        setor_nome: string | null;
        congregacao_nome: string | null;
        ativa: boolean;
    };
    presentes: {
        id: number;
        crianca_id: number;
        nome: string;
        idade: number | null;
        entrada: string;
    }[];
    sessoes: { id: number; data: string; total: number }[];
    entradas_30_dias: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Infantil', href: '/infantil' },
            { title: 'Salas', href: '/infantil/salas' },
            { title: 'Sala', href: '/infantil/salas' },
        ],
    },
});
</script>

<template>
    <Head :title="sala.nome" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            :title="sala.nome"
            :description="`${sala.congregacao_nome ?? 'Sem congregação'}${sala.setor_nome ? ` · ${sala.setor_nome}` : ''}`"
            eyebrow="Sala do infantil"
        >
            <template #actions>
                <StatusTag :tone="sala.ativa ? 'success' : 'neutral'">
                    {{ sala.ativa ? 'Ativa' : 'Inativa' }}
                </StatusTag>
                <Link
                    :href="infantil.salas.index.url()"
                    class="inline-flex items-center gap-2 rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Voltar
                </Link>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Faixa de idade"
                :value="`${sala.idade_minima} a ${sala.idade_maxima}`"
                unit="anos"
                :icon="Baby"
            />
            <StatCard
                label="Capacidade"
                :value="
                    sala.capacidade === null
                        ? 'Sem limite'
                        : String(sala.capacidade)
                "
                :icon="DoorOpen"
                tone="info"
            />
            <StatCard
                label="Na sala agora"
                :value="String(presentes.length)"
                :icon="UsersRound"
                :tone="
                    sala.capacidade !== null &&
                    presentes.length >= sala.capacidade
                        ? 'warning'
                        : 'success'
                "
            />
            <StatCard
                label="Entradas em 30 dias"
                :value="String(entradas_30_dias)"
                :icon="LogIn"
                tone="purple"
            />
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            <section class="adm-card overflow-hidden">
                <p class="adm-eyebrow p-5 pb-3">Na sala agora</p>
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Criança</th>
                            <th>Idade</th>
                            <th>Entrada</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="presente in presentes" :key="presente.id">
                            <td class="font-medium">
                                <Link
                                    :href="
                                        infantil.criancas.show.url(
                                            presente.crianca_id,
                                        )
                                    "
                                    class="hover:underline"
                                >
                                    {{ presente.nome }}
                                </Link>
                            </td>
                            <td>{{ presente.idade ?? '—' }}</td>
                            <td>{{ presente.entrada }}</td>
                        </tr>
                        <tr v-if="presentes.length === 0">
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

            <section class="adm-card overflow-hidden">
                <p class="adm-eyebrow p-5 pb-3">Últimas sessões</p>
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th class="text-right">Crianças</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="sessao in sessoes" :key="sessao.id">
                            <td>{{ formatarData(sessao.data) }}</td>
                            <td class="text-right">{{ sessao.total }}</td>
                        </tr>
                        <tr v-if="sessoes.length === 0">
                            <td
                                colspan="2"
                                class="py-12 text-center text-[13px] text-muted-foreground"
                            >
                                Esta sala ainda não recebeu crianças.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </div>
</template>
