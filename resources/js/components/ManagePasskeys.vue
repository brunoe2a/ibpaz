<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Fingerprint, KeyRound } from 'lucide-vue-next';
import type { Passkey } from '@/types/auth';
import PasskeyItem from '@/components/PasskeyItem.vue';
import PasskeyRegister from '@/components/PasskeyRegister.vue';
import SecaoConfig from '@/components/SecaoConfig.vue';
import { useSwal } from '@/composables/useSwal';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

withDefaults(defineProps<Props>(), {
    canManagePasskeys: false,
    passkeys: () => [],
});

const { confirmDelete, toastError, toastSuccess } = useSwal();

const handleDelete = (passkey: Passkey) => {
    confirmDelete(
        `Remover a passkey "${passkey.name}"? Você não poderá mais usá-la para entrar.`,
        destroy.url(passkey.id),
        {
            onSuccess: () => toastSuccess('Passkey removida.'),
            onError: () =>
                toastError(
                    'Não foi possível remover a passkey. Tente de novo.',
                ),
        },
    );
};

const handleRegisterSuccess = () => {
    toastSuccess('Passkey cadastrada.');
    router.reload();
};
</script>

<template>
    <SecaoConfig
        v-if="canManagePasskeys"
        title="Passkeys"
        description="Entre sem digitar senha, usando a biometria ou o bloqueio de tela do seu aparelho."
        :icon="Fingerprint"
    >
        <div class="space-y-4">
            <div
                class="overflow-hidden rounded-xl border border-border bg-card"
            >
                <template v-if="passkeys.length">
                    <PasskeyItem
                        v-for="passkey in passkeys"
                        :key="passkey.id"
                        :passkey="passkey"
                        @remove="handleDelete"
                    />
                </template>

                <div v-else class="p-8 text-center">
                    <div
                        class="mx-auto mb-3 grid size-12 place-items-center rounded-2xl bg-secondary"
                    >
                        <KeyRound class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium">Nenhuma passkey cadastrada</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Cadastre uma para entrar no sistema sem senha.
                    </p>
                </div>
            </div>

            <PasskeyRegister @success="handleRegisterSuccess" />
        </div>
    </SecaoConfig>
</template>
