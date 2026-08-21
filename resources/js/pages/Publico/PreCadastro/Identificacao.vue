<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import { useSwal } from '@/composables/useSwal';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import * as preCadastro from '@/routes/pre-cadastro';

defineOptions({ layout: PublicoLayout });

/**
 * A máscara de CPF vive só na tela: `IdentificacaoPublicaRequest::prepareForValidation()`
 * já sanitiza o campo de volta para dígitos antes de validar, então mandar o
 * valor mascarado é seguro — o mesmo padrão usado em CEP/telefone no resto
 * da ficha (`:mascara` do `CampoTexto`, via `vMaska`).
 */
const MASCARA_CPF = '###.###.###-##';

const form = useForm({ cpf: '', data_nascimento: '' });

const { toastError } = useSwal();

function enviar(): void {
    form.post(preCadastro.identificar.url(), {
        onError: () =>
            toastError('Confira o CPF e a data de nascimento informados.'),
    });
}
</script>

<template>
    <Head title="Pré-cadastro de membro" />

    <div class="mb-8">
        <p class="adm-eyebrow">Igreja Batista da Paz</p>
        <h1 class="adm-title">Pré-cadastro de membro</h1>
        <p class="mt-2 text-sm text-muted-foreground">
            Informe seu CPF e sua data de nascimento para começar. Se você já é
            membro, a ficha aparece preenchida para você só conferir e
            atualizar; se não for, começamos uma ficha em branco.
        </p>
    </div>

    <form class="adm-card space-y-4 p-6" @submit.prevent="enviar">
        <CampoTexto
            v-model="form.cpf"
            label="CPF"
            placeholder="000.000.000-00"
            :mascara="MASCARA_CPF"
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
            class="inline-flex w-full items-center justify-center gap-2 rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
            :disabled="form.processing"
        >
            Continuar
        </button>
    </form>
</template>
