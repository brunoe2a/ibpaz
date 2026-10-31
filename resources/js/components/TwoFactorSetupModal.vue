<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy } from 'lucide-vue-next';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { useSwal } from '@/composables/useSwal';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { confirm } from '@/routes/two-factor';
import type { TwoFactorConfigContent } from '@/types';

type Props = {
    requiresConfirmation: boolean;
    twoFactorEnabled: boolean;
};

const props = defineProps<Props>();
const isOpen = defineModel<boolean>('isOpen');

const { toastSuccess } = useSwal();
const { copy, copied } = useClipboard();
const { qrCodeSvg, manualSetupKey, clearSetupData, fetchSetupData, errors } =
    useTwoFactorAuth();

const copiarChave = () => {
    copy(manualSetupKey.value || '');
    toastSuccess('Chave copiada.');
};

const aoConfirmar = () => {
    isOpen.value = false;
    toastSuccess('Verificação em duas etapas ativada.');
};

const showVerificationStep = ref(false);
const code = ref<string>('');

const pinInputContainerRef = useTemplateRef('pinInputContainerRef');

const modalConfig = computed<TwoFactorConfigContent>(() => {
    if (props.twoFactorEnabled) {
        return {
            title: 'Verificação em duas etapas ativada',
            description:
                'Ela já está ativa. Se precisar configurar outro aparelho, leia o QR Code ou digite a chave no aplicativo autenticador.',
            buttonText: 'Fechar',
        };
    }

    if (showVerificationStep.value) {
        return {
            title: 'Confirme o código',
            description:
                'Informe o código de 6 dígitos que aparece no aplicativo autenticador.',
            buttonText: 'Continuar',
        };
    }

    return {
        title: 'Ativar verificação em duas etapas',
        description:
            'Leia o QR Code com o aplicativo autenticador ou digite a chave de configuração nele.',
        buttonText: 'Continuar',
    };
});

const handleModalNextStep = () => {
    if (props.requiresConfirmation) {
        showVerificationStep.value = true;

        nextTick(() => {
            pinInputContainerRef.value?.querySelector('input')?.focus();
        });

        return;
    }

    clearSetupData();
    isOpen.value = false;
};

const resetModalState = () => {
    if (props.twoFactorEnabled) {
        clearSetupData();
    }

    showVerificationStep.value = false;
    code.value = '';
};

watch(
    () => isOpen.value,
    async (isOpen) => {
        if (!isOpen) {
            resetModalState();

            return;
        }

        if (!qrCodeSvg.value) {
            await fetchSetupData();
        }
    },
);
</script>

<template>
    <Modal
        :open="!!isOpen"
        eyebrow="Passo a passo"
        :title="modalConfig.title"
        max-width="md"
        @close="isOpen = false"
    >
        <div class="flex flex-col items-center gap-5">
            <p class="text-center text-sm text-muted-foreground">
                {{ modalConfig.description }}
            </p>

            <template v-if="!showVerificationStep">
                <AlertError v-if="errors?.length" :errors="errors" />
                <template v-else>
                    <!--
                        O QR Code fica sempre sobre branco: o leitor do celular
                        precisa de contraste preto sobre branco, mesmo no tema
                        escuro. Por isso não há inversão de cor aqui.
                    -->
                    <div
                        class="relative mx-auto aspect-square w-60 overflow-hidden rounded-xl border border-border bg-white"
                    >
                        <div
                            v-if="!qrCodeSvg"
                            class="absolute inset-0 z-10 flex animate-pulse items-center justify-center bg-secondary"
                        >
                            <Spinner class="size-6" />
                        </div>
                        <div v-else class="relative z-10 p-4">
                            <div
                                v-html="qrCodeSvg"
                                class="flex aspect-square size-full items-center justify-center"
                            />
                        </div>
                    </div>

                    <Button
                        class="h-10 w-full rounded-[10px] font-semibold"
                        @click="handleModalNextStep"
                    >
                        {{ modalConfig.buttonText }}
                    </Button>

                    <div
                        class="relative flex w-full items-center justify-center"
                    >
                        <div
                            class="absolute inset-0 top-1/2 h-px w-full bg-border"
                        />
                        <span class="adm-eyebrow relative bg-card px-2 py-1">
                            ou digite a chave
                        </span>
                    </div>

                    <div
                        class="flex w-full items-stretch overflow-hidden rounded-[10px] border border-border"
                    >
                        <div
                            v-if="!manualSetupKey"
                            class="flex w-full items-center justify-center bg-secondary p-3"
                        >
                            <Spinner />
                        </div>
                        <template v-else>
                            <input
                                type="text"
                                readonly
                                :value="manualSetupKey"
                                aria-label="Chave de configuração"
                                class="w-full bg-card p-3 font-mono text-sm text-foreground outline-none"
                            />
                            <button
                                type="button"
                                aria-label="Copiar chave"
                                class="grid place-items-center border-l border-border px-3 text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                                @click="copiarChave"
                            >
                                <Check
                                    v-if="copied"
                                    class="size-4 text-success"
                                />
                                <Copy v-else class="size-4" />
                            </button>
                        </template>
                    </div>
                </template>
            </template>

            <template v-else>
                <Form
                    v-bind="confirm.form()"
                    error-bag="confirmTwoFactorAuthentication"
                    reset-on-error
                    class="w-full"
                    @finish="code = ''"
                    @success="aoConfirmar"
                    v-slot="{ errors, processing }"
                >
                    <input type="hidden" name="code" :value="code" />
                    <div
                        ref="pinInputContainerRef"
                        class="relative w-full space-y-4"
                    >
                        <div
                            class="flex w-full flex-col items-center justify-center space-y-3 py-2"
                        >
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
                            <InputError :message="errors?.code" />
                        </div>

                        <div class="flex w-full items-center gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                class="h-10 flex-1 rounded-[10px] font-semibold"
                                :disabled="processing"
                                @click="showVerificationStep = false"
                            >
                                Voltar
                            </Button>
                            <Button
                                type="submit"
                                class="h-10 flex-1 rounded-[10px] font-semibold"
                                :disabled="processing || code.length < 6"
                            >
                                Confirmar
                            </Button>
                        </div>
                    </div>
                </Form>
            </template>
        </div>
    </Modal>
</template>
