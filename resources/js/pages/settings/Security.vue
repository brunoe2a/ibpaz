<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { LockKeyhole } from 'lucide-vue-next';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import SecaoConfig from '@/components/SecaoConfig.vue';
import { Button } from '@/components/ui/button';
import { useSwal } from '@/composables/useSwal';
import { edit } from '@/routes/security';
/* @chisel-passkeys */
import type { Props as ManagePasskeysProps } from '@/components/ManagePasskeys.vue';
import ManagePasskeys from '@/components/ManagePasskeys.vue';
/* @end-chisel-passkeys */
/* @chisel-2fa */
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
/* @end-chisel-2fa */

type Props = {
    passwordRules: string;
} /* @chisel-passkeys */ & ManagePasskeysProps /* @end-chisel-passkeys */ /* @chisel-2fa */ &
    ManageTwoFactorProps /* @end-chisel-2fa */;

const props = defineProps<Props>();

const { toastError } = useSwal();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Segurança',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Segurança" />

    <SecaoConfig
        title="Alterar senha"
        description="Use uma senha longa e que você não usa em outro lugar."
        :icon="LockKeyhole"
    >
        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="space-y-5"
            v-slot="{ errors, processing }"
            @error="
                () =>
                    toastError(
                        'Não foi possível alterar a senha. Confira os campos destacados.',
                    )
            "
        >
            <div>
                <label class="field-label" for="current_password">
                    Senha atual
                </label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    class="mt-1"
                    autocomplete="current-password"
                    placeholder="Sua senha atual"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div>
                <label class="field-label" for="password">Nova senha</label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1"
                    autocomplete="new-password"
                    placeholder="Nova senha"
                    :passwordrules="props.passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div>
                <label class="field-label" for="password_confirmation">
                    Confirmar nova senha
                </label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    class="mt-1"
                    autocomplete="new-password"
                    placeholder="Repita a nova senha"
                    :passwordrules="props.passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                class="h-10 rounded-[10px] px-5 font-semibold"
                :disabled="processing"
                data-test="update-password-button"
            >
                Atualizar senha
            </Button>
        </Form>
    </SecaoConfig>

    <!-- @chisel-2fa -->
    <ManageTwoFactor
        :canManageTwoFactor="canManageTwoFactor"
        :requiresConfirmation="requiresConfirmation"
        :twoFactorEnabled="twoFactorEnabled"
    />
    <!-- @end-chisel-2fa -->

    <!-- @chisel-passkeys -->
    <ManagePasskeys
        :canManagePasskeys="canManagePasskeys"
        :passkeys="passkeys"
    />
    <!-- @end-chisel-passkeys -->
</template>
