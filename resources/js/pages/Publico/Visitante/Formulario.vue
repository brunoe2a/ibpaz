<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import { useSwal } from '@/composables/useSwal';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import * as visitanteRoutes from '@/routes/visitante';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{
    congregacoes: { value: string; label: string }[];
    congregacao_padrao: string;
}>();

const { toastError } = useSwal();

const form = useForm({
    congregacao_id: props.congregacao_padrao as string | null,
    nome: '',
    celular: null as string | null,
    email: null as string | null,
    bairro: null as string | null,
    como_conheceu: null as string | null,
    aceita_contato: true,
    consentimento: false,
    site: '',
});

function enviar(): void {
    form.post(visitanteRoutes.enviar.url(), {
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <Head title="Que bom ter você aqui">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="mb-8">
        <p class="adm-eyebrow">Igreja Batista da Paz</p>
        <h1 class="adm-title">Que bom ter você aqui!</h1>
        <p class="mt-2 text-sm text-muted-foreground">
            Deixe seu contato para a gente te conhecer melhor. Só o nome é
            obrigatório.
        </p>
    </div>

    <form class="adm-card flex flex-col gap-4 p-6" @submit.prevent="enviar">
        <CampoSelect
            v-if="congregacoes.length > 1"
            v-model="form.congregacao_id"
            label="Qual igreja você visitou?"
            :opcoes="congregacoes"
            :rotulo-vazio="null"
            :error="form.errors.congregacao_id"
        />
        <CampoTexto
            v-model="form.nome"
            label="Seu nome"
            autocomplete="name"
            :error="form.errors.nome"
        />
        <CampoTexto
            v-model="form.celular"
            label="Celular"
            type="tel"
            mascara="(##) #####-####"
            autocomplete="tel"
            :error="form.errors.celular"
        />
        <CampoTexto
            v-model="form.email"
            label="E-mail"
            type="email"
            autocomplete="email"
            :error="form.errors.email"
        />
        <CampoTexto
            v-model="form.bairro"
            label="Bairro"
            :error="form.errors.bairro"
        />
        <CampoTexto
            v-model="form.como_conheceu"
            label="Como conheceu a igreja?"
            :error="form.errors.como_conheceu"
        />

        <input
            v-model="form.site"
            type="text"
            name="site"
            tabindex="-1"
            autocomplete="off"
            aria-hidden="true"
            class="absolute -left-[9999px] size-px opacity-0"
        />

        <CheckboxField
            v-model="form.aceita_contato"
            label="Aceito que a igreja entre em contato comigo"
        />
        <CheckboxField
            v-model="form.consentimento"
            label="Autorizo a igreja a guardar estes dados para me acompanhar"
            description="Eles ficam só com a igreja. Você pode pedir a exclusão quando quiser."
            :error="form.errors.consentimento"
        />

        <button
            type="submit"
            class="rounded-[10px] bg-primary px-4 py-3 text-sm font-medium text-primary-foreground disabled:opacity-60"
            :disabled="form.processing"
        >
            Enviar
        </button>
    </form>
</template>
