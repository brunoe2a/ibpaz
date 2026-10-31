<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import { formatarData } from '@/lib/mascaras';
import * as galeria from '@/routes/galeria';

defineOptions({ layout: PublicoLayout });

defineProps<{
    albuns: {
        data: {
            titulo: string;
            slug: string;
            data: string | null;
            total_fotos: number;
            capa_url: string;
        }[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
}>();
</script>

<template>
    <Head title="Galeria de fotos">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="flex flex-col gap-6">
        <header class="flex flex-col gap-1">
            <span class="adm-eyebrow">Igreja Batista da Paz</span>
            <h1 class="adm-title text-2xl">Galeria de fotos</h1>
        </header>

        <p
            v-if="albuns.data.length === 0"
            class="adm-card p-8 text-center text-sm text-muted-foreground"
        >
            Nenhum álbum publicado por enquanto.
        </p>

        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="album in albuns.data"
                :key="album.slug"
                :href="galeria.album.url(album.slug)"
                class="adm-card flex flex-col overflow-hidden transition-colors hover:border-primary"
            >
                <img
                    :src="album.capa_url"
                    alt=""
                    loading="lazy"
                    class="aspect-video w-full bg-muted object-cover"
                />
                <div class="flex flex-col gap-1 p-4">
                    <span class="adm-title text-base">{{ album.titulo }}</span>
                    <span class="text-[12.5px] text-muted-foreground">
                        <template v-if="album.data">
                            {{ formatarData(album.data) }} ·
                        </template>
                        {{ album.total_fotos }} foto(s)
                    </span>
                </div>
            </Link>
        </div>

        <Paginacao
            :links="albuns.links"
            :de="albuns.from"
            :ate="albuns.to"
            :total="albuns.total"
        />
    </div>
</template>
