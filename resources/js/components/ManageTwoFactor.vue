<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { ShieldCheck, ShieldOff, Smartphone } from 'lucide-vue-next';
import { onUnmounted, ref } from 'vue';
import SecaoConfig from '@/components/SecaoConfig.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { Button } from '@/components/ui/button';
import { useSwal } from '@/composables/useSwal';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    twoFactorEnabled: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const { confirmAction, toastError, toastSuccess } = useSwal();
const showSetupModal = ref<boolean>(false);
const desativando = ref<boolean>(false);

const desativar = async () => {
    const confirmado = await confirmAction(
        'Desativar a verificação em duas etapas?',
        'Sua conta volta a ser protegida só pela senha.',
        'Sim, desativar',
    );

    if (!confirmado) {
        return;
    }

    router.delete(disable.url(), {
        preserveScroll: true,
        onStart: () => (desativando.value = true),
        onFinish: () => (desativando.value = false),
        onSuccess: () => toastSuccess('Verificação em duas etapas desativada.'),
        onError: () => toastError('Não foi possível desativar. Tente de novo.'),
    });
};

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <SecaoConfig
        v-if="canManageTwoFactor"
        title="Verificação em duas etapas"
        description="Além da senha, o login pede um código de 6 dígitos gerado no seu celular."
        :icon="Smartphone"
    >
        <div v-if="!twoFactorEnabled" class="flex flex-col items-start gap-4">
            <p class="text-sm text-muted-foreground">
                Ao ativar, você instala um aplicativo autenticador (como o
                Google Authenticator ou o Microsoft Authenticator), lê um QR
                Code e passa a informar o código que ele mostra a cada login.
            </p>

            <Button
                v-if="hasSetupData"
                class="h-10 rounded-[10px] px-5 font-semibold"
                @click="showSetupModal = true"
            >
                <ShieldCheck />
                Continuar a configuração
            </Button>
            <Form
                v-else
                v-bind="enable.form()"
                @success="showSetupModal = true"
                #default="{ processing }"
            >
                <Button
                    type="submit"
                    class="h-10 rounded-[10px] px-5 font-semibold"
                    :disabled="processing"
                >
                    <ShieldCheck />
                    Ativar verificação em duas etapas
                </Button>
            </Form>
        </div>

        <div v-else class="flex flex-col items-start gap-4">
            <p class="text-sm text-muted-foreground">
                Ela está ativa. A cada login, o sistema pede o código do seu
                aplicativo autenticador.
            </p>

            <Button
                variant="destructive"
                class="h-10 rounded-[10px] px-5 font-semibold"
                :disabled="desativando"
                @click="desativar"
            >
                <ShieldOff />
                Desativar verificação em duas etapas
            </Button>

            <TwoFactorRecoveryCodes />
        </div>

        <TwoFactorSetupModal
            v-model:isOpen="showSetupModal"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />
    </SecaoConfig>
</template>
