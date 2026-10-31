<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarDays, MapPin, ScanLine } from 'lucide-vue-next';
import PageHero from '@/components/PageHero.vue';
import { formatarData } from '@/lib/mascaras';
import * as portaria from '@/routes/portaria';

defineProps<{
    eventos: {
        id: number;
        nome: string;
        local: string | null;
        congregacao_nome: string | null;
        data_inicio: string;
        data_fim: string;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Portaria', href: '/portaria' }] },
});
</script>

<template>
    <Head title="Portaria" />

    <div class="flex flex-col gap-5 p-4 md:p-6">
        <PageHero
            title="Portaria"
            description="Escolha o evento para conferir as credenciais na entrada."
            eyebrow="Agenda"
        />

        <!--
            `<a>` em vez de `<Link>`: a câmera só é liberada no cabeçalho da
            página da portaria, e cabeçalho vale para o documento. Uma troca de
            tela do Inertia manteria o bloqueio da página anterior.
        -->
        <div class="grid gap-3 md:grid-cols-2">
            <a
                v-for="evento in eventos"
                :key="evento.id"
                :href="portaria.show.url(evento.id)"
                class="adm-card flex flex-col gap-2 p-4 transition-colors hover:border-primary"
            >
                <span class="adm-title text-base">{{ evento.nome }}</span>
                <span
                    class="inline-flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <CalendarDays class="size-4" />
                    {{ formatarData(evento.data_inicio) }}
                    <template v-if="evento.data_fim !== evento.data_inicio">
                        a {{ formatarData(evento.data_fim) }}
                    </template>
                </span>
                <span
                    v-if="evento.local"
                    class="inline-flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <MapPin class="size-4" />
                    {{ evento.local }}
                </span>
                <span
                    class="mt-1 inline-flex items-center gap-1.5 text-sm font-medium text-primary"
                >
                    <ScanLine class="size-4" />
                    Abrir portaria
                </span>
            </a>
        </div>

        <p
            v-if="eventos.length === 0"
            class="adm-card p-8 text-center text-sm text-muted-foreground"
        >
            Nenhum evento em andamento ou por vir.
        </p>
    </div>
</template>
