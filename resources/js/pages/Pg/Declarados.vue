<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHero from '@/components/PageHero.vue';
import pg from '@/routes/pg';

defineProps<{
    pessoas: {
        id: number;
        nome: string;
        pg_qual: string | null;
        sugestoes: { id: number; nome: string }[];
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Declarados sem vínculo', href: '/pgs/declarados' },
        ],
    },
});
</script>

<template>
    <Head title="Declarados sem vínculo" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Declarados sem "
            title-accent="vínculo"
            description="Quem disse que está em PG e não tem vínculo. Nada é feito sozinho: abra o PG e inclua a pessoa."
        />

        <section class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Pessoa</th>
                        <th>Declarou</th>
                        <th>Sugestões</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="pessoa in pessoas" :key="pessoa.id">
                        <td class="font-medium">{{ pessoa.nome }}</td>
                        <td>{{ pessoa.pg_qual }}</td>
                        <td>
                            <Link
                                v-for="grupo in pessoa.sugestoes"
                                :key="grupo.id"
                                :href="pg.show.url(grupo.id)"
                                class="mr-2 text-primary"
                            >
                                {{ grupo.nome }}
                            </Link>
                        </td>
                    </tr>
                    <tr v-if="pessoas.length === 0">
                        <td
                            colspan="3"
                            class="py-12 text-center text-[13px] text-muted-foreground"
                        >
                            Ninguém nessa situação.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
