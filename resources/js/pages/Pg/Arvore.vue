<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Abas from '@/components/Abas.vue';
import PageHero from '@/components/PageHero.vue';
import pg from '@/routes/pg';

type GrupoDaArvore = {
    id: number;
    nome: string;
    origem_pg_id: number | null;
    status: string;
};

const props = defineProps<{
    redes: {
        id: number;
        nome: string;
        regioes: {
            id: number;
            nome: string;
            grupos: { id: number; nome: string; lider: string | null }[];
        }[];
    }[];
    grupos: GrupoDaArvore[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Árvore', href: '/pgs/arvore' },
        ],
    },
});

const aba = ref('organizacao');

/** Cada PG com a profundidade, na ordem de quem nasceu de quem. */
const linhagem = computed(() => {
    const lista: (GrupoDaArvore & { nivel: number })[] = [];
    const descer = (origem: number | null, nivel: number): void => {
        for (const grupo of props.grupos.filter(
            (g) => g.origem_pg_id === origem,
        )) {
            lista.push({ ...grupo, nivel });
            descer(grupo.id, nivel + 1);
        }
    };

    descer(null, 0);

    return lista;
});
</script>

<template>
    <Head title="Árvore dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero title="Ár" title-accent="vore" />

        <Abas
            v-model="aba"
            :abas="[
                { id: 'organizacao', rotulo: 'Organização' },
                { id: 'multiplicacao', rotulo: 'Multiplicação' },
            ]"
        />

        <div v-if="aba === 'organizacao'" class="flex flex-col gap-4">
            <section
                v-for="rede in redes"
                :key="rede.id"
                class="adm-card flex flex-col gap-3 p-5"
            >
                <h2 class="adm-title text-sm">{{ rede.nome }}</h2>
                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <div
                        v-for="regiao in rede.regioes"
                        :key="regiao.id"
                        class="rounded-[10px] border border-border p-3"
                    >
                        <p class="adm-eyebrow mb-2">{{ regiao.nome }}</p>
                        <Link
                            v-for="grupo in regiao.grupos"
                            :key="grupo.id"
                            :href="pg.show.url(grupo.id)"
                            class="block text-sm hover:text-primary"
                        >
                            {{ grupo.nome }}
                            <span class="text-muted-foreground">
                                {{ grupo.lider }}
                            </span>
                        </Link>
                    </div>
                </div>
            </section>
        </div>

        <section v-else class="adm-card flex flex-col gap-1 p-5 text-sm">
            <Link
                v-for="grupo in linhagem"
                :key="grupo.id"
                :href="pg.show.url(grupo.id)"
                class="hover:text-primary"
                :class="{ 'opacity-50': grupo.status === 'encerrado' }"
                :style="{ paddingLeft: `${grupo.nivel * 1.5}rem` }"
            >
                <span v-if="grupo.nivel > 0" class="text-muted-foreground">
                    └
                </span>
                {{ grupo.nome }}
            </Link>
        </section>
    </div>
</template>
