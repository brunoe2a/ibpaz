<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import 'leaflet/dist/leaflet.css';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import PageHero from '@/components/PageHero.vue';
import { linkDoWaze, linkDoWhatsApp } from '@/lib/localizacaoPg';
import pg from '@/routes/pg';

const props = defineProps<{
    pontos: { id: number; nome: string; lat: number; lng: number }[];
    sem_ponto: {
        id: number;
        nome: string;
        endereco: string | null;
        cidade: string | null;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Mapa', href: '/pgs/mapa' },
        ],
    },
});

const alvo = ref<HTMLElement | null>(null);
let mapa: { remove: () => void } | null = null;

onMounted(async () => {
    if (!alvo.value || props.pontos.length === 0) {
        return;
    }

    const L = await import('leaflet');
    const instancia = L.map(alvo.value);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap',
    }).addTo(instancia);

    // Marcador de círculo: o ícone padrão do Leaflet pede imagem pela URL do pacote.
    const marcas = props.pontos.map((ponto) =>
        L.circleMarker([ponto.lat, ponto.lng], { radius: 8 })
            .addTo(instancia)
            .bindPopup(balao(ponto)),
    );

    instancia.fitBounds(L.featureGroup(marcas).getBounds().pad(0.2));
    mapa = instancia;
});

// Elemento montado à mão: o texto do popup do Leaflet é HTML, e o nome vem do cadastro.
function balao(ponto: { nome: string; lat: number; lng: number }): HTMLElement {
    const caixa = document.createElement('div');
    const nome = document.createElement('strong');
    nome.textContent = ponto.nome;
    caixa.append(nome);

    for (const [texto, href] of [
        ['Abrir no Waze', linkDoWaze(ponto.lat, ponto.lng)],
        [
            'Compartilhar no WhatsApp',
            linkDoWhatsApp(ponto.nome, ponto.lat, ponto.lng),
        ],
    ]) {
        const link = document.createElement('a');
        link.textContent = texto;
        link.href = href;
        link.target = '_blank';
        link.rel = 'noopener';
        link.style.display = 'block';
        caixa.append(link);
    }

    return caixa;
}

onBeforeUnmount(() => mapa?.remove());

function comoChegar(endereco: string | null, cidade: string | null): string {
    const destino = encodeURIComponent(
        [endereco, cidade].filter(Boolean).join(', '),
    );

    return `https://www.google.com/maps/search/?api=1&query=${destino}`;
}
</script>

<template>
    <Head title="Mapa dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Ma"
            title-accent="pa"
            description="Só aparecem os PGs cujo endereço você pode ver."
        />

        <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
            <section class="adm-card overflow-hidden">
                <div
                    v-if="pontos.length > 0"
                    ref="alvo"
                    class="h-[480px] w-full"
                />
                <p
                    v-else
                    class="p-10 text-center text-sm text-muted-foreground"
                >
                    Nenhum PG com localização.
                </p>
            </section>

            <section class="adm-card flex flex-col gap-2 p-5 text-sm">
                <h2 class="adm-title text-sm">Sem ponto no mapa</h2>
                <div v-for="grupo in sem_ponto" :key="grupo.id">
                    <Link
                        :href="pg.show.url(grupo.id)"
                        class="font-medium hover:text-primary"
                    >
                        {{ grupo.nome }}
                    </Link>
                    <a
                        v-if="grupo.endereco"
                        :href="comoChegar(grupo.endereco, grupo.cidade)"
                        target="_blank"
                        rel="noopener"
                        class="ml-2 text-primary"
                    >
                        Como chegar
                    </a>
                </div>
            </section>
        </div>
    </div>
</template>
