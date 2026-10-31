<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import ResumoDoEvento from '@/components/ResumoDoEvento.vue';
import type { EventoPublico } from '@/components/ResumoDoEvento.vue';
import { useSwal } from '@/composables/useSwal';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import * as inscricaoEvento from '@/routes/inscricao-evento';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{
    evento: EventoPublico;
    primeiro_nome: string | null;
}>();

const form = useForm({
    nome: '',
    telefone: '',
    email: '',
    consentimento: false,
});

const { toastError } = useSwal();

const erroGeral = computed(
    () => (form.errors as Record<string, string | undefined>).inscricao,
);

function enviar(): void {
    form.post(inscricaoEvento.inscrever.url(props.evento.slug), {
        onError: () => toastError('Não foi possível concluir a inscrição.'),
    });
}
</script>

<template>
    <Head title="Dados da inscrição">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <ResumoDoEvento :evento="evento" />

    <form class="adm-card mt-6 space-y-4 p-6" @submit.prevent="enviar">
        <div>
            <h2 class="adm-title text-base">
                {{
                    primeiro_nome
                        ? `Olá, ${primeiro_nome}!`
                        : 'Seus dados para a inscrição'
                }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    primeiro_nome
                        ? 'Encontramos sua ficha de membro. Falta só o e-mail para enviar o link da inscrição.'
                        : 'Vamos enviar o link da inscrição para o seu e-mail.'
                }}
            </p>
        </div>

        <template v-if="!primeiro_nome">
            <CampoTexto
                v-model="form.nome"
                label="Nome completo"
                autocomplete="name"
                :error="form.errors.nome"
            />
            <CampoTexto
                v-model="form.telefone"
                label="Telefone com DDD"
                placeholder="(65) 99999-9999"
                :mascara="['(##) ####-####', '(##) #####-####']"
                autocomplete="tel"
                :error="form.errors.telefone"
            />
        </template>

        <CampoTexto
            v-model="form.email"
            label="E-mail"
            type="email"
            autocomplete="email"
            :error="form.errors.email"
        />

        <CheckboxField
            v-model="form.consentimento"
            label="Autorizo a Igreja Batista da Paz a usar estes dados para a minha inscrição neste evento."
            :error="form.errors.consentimento"
        />

        <InputError :message="erroGeral" />

        <button
            type="submit"
            class="inline-flex w-full items-center justify-center rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
            :disabled="form.processing"
        >
            {{
                form.processing
                    ? 'Enviando...'
                    : evento.gratuito
                      ? 'Confirmar inscrição'
                      : 'Continuar para o pagamento'
            }}
        </button>
    </form>
</template>
