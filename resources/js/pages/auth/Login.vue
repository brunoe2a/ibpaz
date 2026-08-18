<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
</script>

<template>
    <Head title="Entrar" />

    <div v-if="status" class="mb-4 text-sm font-medium text-success">
        {{ status }}
    </div>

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
                :tabindex="1"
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
                    :tabindex="5"
                >
                    Esqueceu sua senha?
                </TextLink>
            </div>
            <PasswordInput
                id="password"
                name="password"
                class="mt-1"
                required
                :tabindex="2"
                autocomplete="current-password"
                placeholder="Sua senha"
            />
            <InputError :message="errors.password" />
        </div>

        <label
            for="remember"
            class="flex items-center gap-2.5 text-sm text-foreground"
        >
            <Checkbox id="remember" name="remember" :tabindex="3" />
            <span>Lembrar de mim</span>
        </label>

        <Button
            type="submit"
            class="mt-1 w-full"
            :tabindex="4"
            :disabled="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            Entrar
        </Button>
    </Form>
</template>
