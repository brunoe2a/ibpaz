<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CheckCircle2 } from 'lucide-vue-next';
import PublicoLayout from '@/layouts/PublicoLayout.vue';

defineOptions({ layout: PublicoLayout });
</script>

<template>
    <Head title="Obrigado">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="adm-card p-8 text-center">
        <div
            class="mx-auto grid size-14 place-items-center rounded-full bg-success-soft text-success-soft-foreground"
        >
            <CheckCircle2 class="size-7" />
        </div>

        <p class="mt-5 text-lg font-medium">Obrigado pela visita!</p>

        <p class="mx-auto mt-2 max-w-sm text-sm text-muted-foreground">
            Recebemos seu contato. Volte sempre, a casa é sua.
        </p>
    </div>
</template>
