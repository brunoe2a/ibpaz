<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Eye, EyeOff, LockKeyhole, RefreshCw } from 'lucide-vue-next';
import { nextTick, onMounted, ref, useTemplateRef } from 'vue';
import AlertError from '@/components/AlertError.vue';
import { Button } from '@/components/ui/button';
import { useSwal } from '@/composables/useSwal';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

const { recoveryCodesList, fetchRecoveryCodes, errors } = useTwoFactorAuth();
const { toastSuccess } = useSwal();

const aoRegerar = async () => {
    await fetchRecoveryCodes();
    toastSuccess('Novos códigos gerados. Os anteriores não valem mais.');
};
const isRecoveryCodesVisible = ref<boolean>(false);
const recoveryCodeSectionRef = useTemplateRef('recoveryCodeSectionRef');

const toggleRecoveryCodesVisibility = async () => {
    if (!isRecoveryCodesVisible.value && !recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }

    isRecoveryCodesVisible.value = !isRecoveryCodesVisible.value;

    if (isRecoveryCodesVisible.value) {
        await nextTick();
        recoveryCodeSectionRef.value?.scrollIntoView({ behavior: 'smooth' });
    }
};

onMounted(async () => {
    if (!recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }
});
</script>

<template>
    <div class="w-full rounded-xl border border-border bg-secondary/40 p-4">
        <div class="flex items-start gap-3">
            <LockKeyhole class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div class="space-y-0.5">
                <h3 class="adm-title text-sm">Códigos de recuperação</h3>
                <p class="text-sm text-muted-foreground">
                    Se você perder o celular, estes códigos devolvem o acesso à
                    conta. Guarde-os num gerenciador de senhas.
                </p>
            </div>
        </div>

        <div
            class="mt-4 flex flex-col gap-3 select-none sm:flex-row sm:items-center sm:justify-between"
        >
            <Button
                variant="outline"
                class="h-9 w-fit rounded-[10px] font-semibold"
                @click="toggleRecoveryCodesVisibility"
            >
                <component
                    :is="isRecoveryCodesVisible ? EyeOff : Eye"
                    class="size-4"
                />
                {{ isRecoveryCodesVisible ? 'Ocultar' : 'Ver' }} códigos
            </Button>

            <Form
                v-if="isRecoveryCodesVisible && recoveryCodesList.length"
                v-bind="regenerateRecoveryCodes.form()"
                method="post"
                :options="{ preserveScroll: true }"
                @success="aoRegerar"
                #default="{ processing }"
            >
                <Button
                    variant="secondary"
                    type="submit"
                    class="h-9 rounded-[10px] font-semibold"
                    :disabled="processing"
                >
                    <RefreshCw />
                    Gerar novos códigos
                </Button>
            </Form>
        </div>

        <div
            :class="[
                'relative overflow-hidden transition-all duration-300',
                isRecoveryCodesVisible ? 'h-auto opacity-100' : 'h-0 opacity-0',
            ]"
        >
            <div v-if="errors?.length" class="mt-4">
                <AlertError :errors="errors" />
            </div>
            <div v-else class="mt-4 space-y-3">
                <div
                    ref="recoveryCodeSectionRef"
                    class="grid gap-1 rounded-[10px] border border-border bg-card p-4 font-mono text-sm"
                >
                    <div v-if="!recoveryCodesList.length" class="space-y-2">
                        <div
                            v-for="n in 8"
                            :key="n"
                            class="h-4 animate-pulse rounded bg-muted-foreground/20"
                        ></div>
                    </div>
                    <div
                        v-else
                        v-for="(code, index) in recoveryCodesList"
                        :key="index"
                    >
                        {{ code }}
                    </div>
                </div>
                <p class="text-xs text-muted-foreground select-none">
                    Cada código vale uma única vez e some da lista depois de
                    usado. Quando restarem poucos, use "Gerar novos códigos".
                </p>
            </div>
        </div>
    </div>
</template>
