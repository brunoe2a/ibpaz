<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Palette } from 'lucide-vue-next';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import SecaoConfig from '@/components/SecaoConfig.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Aparência',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Aparência" />

    <SecaoConfig
        title="Tema do sistema"
        description="Escolha entre o tema claro, o escuro ou o que o seu aparelho estiver usando. A escolha vale só para este navegador."
        :icon="Palette"
    >
        <AppearanceTabs />
    </SecaoConfig>
</template>
