<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import ResumoDoEvento from '@/components/ResumoDoEvento.vue';
import type { EventoPublico } from '@/components/ResumoDoEvento.vue';
import { useSwal } from '@/composables/useSwal';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import * as inscricaoEvento from '@/routes/inscricao-evento';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{ evento: EventoPublico }>();

const form = useForm({ cpf: '', data_nascimento: '' });
const { toastError } = useSwal();

const aviso = computed(() => {
    if (!props.evento.abertas) {
        return 'As inscrições deste evento não estão abertas agora.';
    }

    return props.evento.tem_vaga ? null : 'As vagas deste evento acabaram.';
});

function enviar(): void {
    form.post(inscricaoEvento.identificar.url(props.evento.slug), {
        onError: () =>
            toastError('Confira o CPF e a data de nascimento informados.'),
    });
}
</script>

<template>
    <Head :title="evento.nome">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <ResumoDoEvento :evento="evento" />

    <p v-if="aviso" class="adm-card mt-6 p-6 text-sm text-muted-foreground">
        {{ aviso }}
    </p>

    <form v-else class="adm-card mt-6 space-y-4 p-6" @submit.prevent="enviar">
        <div>
            <h2 class="adm-title text-base">Fazer minha inscrição</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    evento.so_membros
                        ? 'Este evento é para membros. Vamos conferir seus dados na ficha da igreja.'
                        : 'Se você é membro, conferimos seus dados na ficha da igreja. Visitantes também podem se inscrever.'
                }}
            </p>
        </div>

        <CampoTexto
            v-model="form.cpf"
            label="CPF"
            placeholder="000.000.000-00"
            mascara="###.###.###-##"
            autocomplete="off"
            :error="form.errors.cpf"
        />

        <CampoData
            v-model="form.data_nascimento"
            label="Data de nascimento"
            :error="form.errors.data_nascimento"
        />

        <button
            type="submit"
            class="inline-flex w-full items-center justify-center rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
            :disabled="form.processing"
        >
            Continuar
        </button>
    </form>
</template>
