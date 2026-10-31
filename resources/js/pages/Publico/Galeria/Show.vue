<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { ref } from 'vue';
import GradeDeFotos from '@/components/galeria/GradeDeFotos.vue';
import VisualizadorDeFotos from '@/components/galeria/VisualizadorDeFotos.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import { formatarData } from '@/lib/mascaras';
import * as galeria from '@/routes/galeria';

defineOptions({ layout: PublicoLayout });

defineProps<{
    album: { titulo: string; descricao: string | null; data: string | null };
    fotos: {
        data: { id: number; miniatura_url: string; grande_url: string }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

const fotoAberta = ref<number | null>(null);
</script>

<template>
    <Head :title="album.titulo">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="flex flex-col gap-6">
        <Link
            :href="galeria.index.url()"
            class="inline-flex items-center gap-1.5 self-start text-[12.5px] font-medium text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-3.5" />
            Todos os álbuns
        </Link>

        <header class="flex flex-col gap-1">
            <span v-if="album.data" class="adm-eyebrow">
                {{ formatarData(album.data) }}
            </span>
            <h1 class="adm-title text-2xl">{{ album.titulo }}</h1>
            <p v-if="album.descricao" class="text-sm text-muted-foreground">
                {{ album.descricao }}
            </p>
        </header>

        <GradeDeFotos :fotos="fotos.data" @abrir="fotoAberta = $event" />

        <Paginacao
            :links="fotos.links"
            :de="fotos.from"
            :ate="fotos.to"
            :total="fotos.total"
        />
    </div>

    <VisualizadorDeFotos v-model:indice="fotoAberta" :fotos="fotos.data" />
</template>
