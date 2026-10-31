<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import AvisoDeStatus from '@/components/AvisoDeStatus.vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Esqueci minha senha',
        description: 'Informe seu e-mail para receber o link de redefinição',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Esqueci minha senha" />

    <AvisoDeStatus :message="status" class="mb-5" />

    <div class="space-y-6">
        <Form v-bind="email.form()" v-slot="{ errors, processing }">
            <div>
                <label class="field-label" for="email">E-mail</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    class="field-input mt-1"
                    autocomplete="off"
                    autofocus
                    placeholder="nome@exemplo.com.br"
                />
                <InputError :message="errors.email" />
            </div>

            <Button
                class="mt-6 h-10 w-full rounded-[10px] font-semibold"
                :disabled="processing"
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                Enviar link de redefinição
            </Button>
        </Form>

        <div class="space-x-1 text-center text-sm text-muted-foreground">
            <span>Ou volte para</span>
            <TextLink :href="login()">entrar</TextLink>
        </div>
    </div>
</template>
