<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Código de recuperação',
            description:
                'Informe um dos códigos de recuperação que você guardou ao ativar a verificação em duas etapas.',
            buttonText: 'usar o aplicativo autenticador',
        };
    }

    return {
        title: 'Código de autenticação',
        description:
            'Informe o código gerado pelo seu aplicativo autenticador.',
        buttonText: 'usar um código de recuperação',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head title="Autenticação em duas etapas" />

    <div class="space-y-6">
        <template v-if="!showRecoveryInput">
            <Form
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div
                    class="flex flex-col items-center justify-center space-y-3 text-center"
                >
                    <div class="flex w-full items-center justify-center">
                        <InputOTP
                            id="otp"
                            v-model="code"
                            :maxlength="6"
                            :disabled="processing"
                            autofocus
                        >
                            <InputOTPGroup>
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                    </div>
                    <InputError :message="errors.code" />
                </div>
                <Button
                    type="submit"
                    class="h-10 w-full rounded-[10px] font-semibold"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    Continuar
                </Button>
                <div class="text-center text-sm text-muted-foreground">
                    <span>Ou você pode </span>
                    <button
                        type="button"
                        class="font-medium text-primary underline decoration-primary/30 underline-offset-4 transition-colors hover:decoration-current"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <label class="field-label" for="recovery_code">
                    Código de recuperação
                </label>
                <input
                    id="recovery_code"
                    name="recovery_code"
                    type="text"
                    class="field-input mt-1"
                    placeholder="Informe o código de recuperação"
                    autocomplete="off"
                    :autofocus="showRecoveryInput"
                    required
                />
                <InputError :message="errors.recovery_code" />
                <Button
                    type="submit"
                    class="h-10 w-full rounded-[10px] font-semibold"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    Continuar
                </Button>

                <div class="text-center text-sm text-muted-foreground">
                    <span>Ou você pode </span>
                    <button
                        type="button"
                        class="font-medium text-primary underline decoration-primary/30 underline-offset-4 transition-colors hover:decoration-current"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
</template>
