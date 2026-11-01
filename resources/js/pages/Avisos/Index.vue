<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import MuralDeRecados from '@/components/MuralDeRecados.vue';
import type { RecadoDoMural } from '@/components/MuralDeRecados.vue';
import PageHero from '@/components/PageHero.vue';
import { limpar } from '@/routes/avisos';

defineProps<{
    recados: RecadoDoMural[];
    avisos: {
        id: string;
        titulo: string;
        texto: string;
        url: string | null;
        data: string | null;
        lido: boolean;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Avisos', href: '/avisos' }] },
});

function dataCurta(valor: string | null): string {
    return valor ? new Date(valor).toLocaleDateString('pt-BR') : '';
}
</script>

<template>
    <Head title="Avisos" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Seus "
            title-accent="avisos"
            description="Recados da igreja e lembretes para você."
        />

        <MuralDeRecados :recados="recados" />

        <section class="adm-card flex flex-col gap-3 p-5">
            <div class="flex items-center justify-between gap-3">
                <p class="adm-eyebrow">Lembretes</p>
                <button
                    v-if="avisos.some((aviso) => aviso.lido)"
                    type="button"
                    class="text-xs text-muted-foreground hover:text-foreground"
                    @click="
                        router.delete(limpar.url(), { preserveScroll: true })
                    "
                >
                    Limpar os lidos
                </button>
            </div>

            <component
                :is="aviso.url ? Link : 'div'"
                v-for="aviso in avisos"
                :key="aviso.id"
                :href="aviso.url ?? undefined"
                class="block rounded-lg border-l-2 py-1 pl-4"
                :class="aviso.lido ? 'border-border' : 'border-primary'"
            >
                <p class="text-sm font-medium">{{ aviso.titulo }}</p>
                <p class="text-[13px] text-muted-foreground">
                    {{ aviso.texto }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ dataCurta(aviso.data) }}
                </p>
            </component>

            <p
                v-if="avisos.length === 0"
                class="py-6 text-center text-[13px] text-muted-foreground"
            >
                Nenhum lembrete por enquanto.
            </p>
        </section>
    </div>
</template>
