<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{ url: string; concluido: boolean }>();

const enviando = ref(false);

function confirmar(): void {
    enviando.value = true;
    router.post(
        props.url,
        {},
        {
            onFinish: () => {
                enviando.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Parar de receber e-mails">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="adm-card p-8 text-center">
        <template v-if="concluido">
            <p class="text-lg font-medium">Pronto, você saiu da lista.</p>
            <p class="mt-2 text-sm text-muted-foreground">
                Você não vai mais receber os e-mails da igreja. Avisos sobre sua
                inscrição ou senha continuam chegando.
            </p>
        </template>

        <template v-else>
            <p class="text-lg font-medium">
                Parar de receber e-mails da igreja?
            </p>
            <button
                type="button"
                class="mt-6 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="enviando"
                @click="confirmar"
            >
                Não quero mais receber
            </button>
        </template>
    </div>
</template>
