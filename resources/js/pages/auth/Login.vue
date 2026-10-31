<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import AvisoDeStatus from '@/components/AvisoDeStatus.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
/* @chisel-passkeys */
import PasskeyVerify from '@/components/PasskeyVerify.vue';
/* @end-chisel-passkeys */

defineOptions({
    layout: {
        title: 'Entrar na sua conta',
        description: 'Informe seu e-mail e senha para entrar',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

// O CheckboxField é booleano e não manda `name` sozinho: o valor segue num
// campo oculto, que o Fortify lê com `boolean('remember')`.
const lembrar = ref(false);
</script>

<template>
    <Head title="Entrar" />

    <AvisoDeStatus :message="status" class="mb-5" />

    <!-- @chisel-passkeys -->
    <PasskeyVerify />
    <!-- @end-chisel-passkeys -->

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div>
            <label class="field-label" for="email">E-mail</label>
            <input
                id="email"
                type="email"
                name="email"
                class="field-input mt-1"
                required
                autofocus
                autocomplete="email"
                placeholder="nome@exemplo.com.br"
            />
            <InputError :message="errors.email" />
        </div>

        <div>
            <div class="flex items-center justify-between">
                <label class="field-label" for="password">Senha</label>
                <TextLink
                    v-if="canResetPassword"
                    :href="request()"
                    class="text-xs"
                >
                    Esqueceu sua senha?
                </TextLink>
            </div>
            <PasswordInput
                id="password"
                name="password"
                class="mt-1"
                required
                autocomplete="current-password"
                placeholder="Sua senha"
            />
            <InputError :message="errors.password" />
        </div>

        <input type="hidden" name="remember" :value="lembrar ? 'on' : ''" />
        <CheckboxField v-model="lembrar" label="Lembrar de mim" />

        <Button
            type="submit"
            class="mt-1 h-10 w-full rounded-[10px] font-semibold"
            :disabled="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            Entrar
        </Button>
    </Form>
</template>
