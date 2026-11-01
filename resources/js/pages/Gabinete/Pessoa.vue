<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';
import { formatarData } from '@/lib/mascaras';
import gabinete from '@/routes/gabinete';

defineProps<{
    nome: string;
    atendimentos: { id: number; data: string; tipo: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Atendimentos', href: '/gabinete/atendimentos' },
            { title: 'Histórico', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Histórico" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero :title="nome" eyebrow="Histórico no gabinete" />

        <ol class="adm-card flex flex-col gap-3 p-5">
            <li
                v-for="item in atendimentos"
                :key="item.id"
                class="border-l-2 border-border pl-4"
            >
                <Link
                    :href="gabinete.atendimentos.show.url(item.id)"
                    class="text-sm font-medium text-primary"
                >
                    {{ formatarData(item.data) }}
                </Link>
                <p class="text-xs text-muted-foreground">{{ item.tipo }}</p>
            </li>
            <li
                v-if="atendimentos.length === 0"
                class="text-sm text-muted-foreground"
            >
                Nenhum atendimento que você possa ler.
            </li>
        </ol>
    </div>
</template>
