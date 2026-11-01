<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import ArquivoField from '@/components/ArquivoField.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import { formatarData } from '@/lib/mascaras';
import pg from '@/routes/pg';

const props = defineProps<{
    congregacao_id: number | null;
    temas: {
        id: number;
        data: string;
        titulo: string;
        material_url: string | null;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Temas', href: '/pgs/temas' },
        ],
    },
});

const { pode } = usePermissoes();

const form = useForm({
    congregacao_id: props.congregacao_id,
    data_tema: null as string | null,
    titulo: '',
    material: null as File | null,
});

function salvar(): void {
    form.post(pg.temas.store.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => form.reset('titulo', 'data_tema', 'material'),
    });
}
</script>

<template>
    <Head title="Temas dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Te"
            title-accent="mas"
            description="O material da semana, para os líderes baixarem."
        />

        <form
            v-if="pode('pequenos-grupos.cadastrar')"
            class="adm-card grid gap-3 p-5 sm:grid-cols-3"
            @submit.prevent="salvar"
        >
            <CampoData
                v-model="form.data_tema"
                label="Data"
                :error="form.errors.data_tema"
            />
            <CampoTexto
                v-model="form.titulo"
                label="Título"
                :error="form.errors.titulo"
            />
            <div>
                <label class="field-label">Material em PDF</label>
                <ArquivoField
                    accept="application/pdf"
                    class="mt-1"
                    texto="Escolher PDF"
                    :selecionados="form.material"
                    @change="
                        form.material =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-3"
                :disabled="form.processing"
            >
                Publicar tema
            </button>
        </form>

        <section class="adm-card overflow-hidden">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Tema</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="tema in temas" :key="tema.id">
                        <td>{{ formatarData(tema.data) }}</td>
                        <td class="font-medium">{{ tema.titulo }}</td>
                        <td class="text-right">
                            <a
                                v-if="tema.material_url"
                                :href="tema.material_url"
                                class="text-[13px] font-medium text-primary"
                            >
                                Material
                            </a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
