<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { TriangleAlert } from 'lucide-vue-next';
import { ref, useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import SecaoConfig from '@/components/SecaoConfig.vue';
import { Button } from '@/components/ui/button';
import { useSwal } from '@/composables/useSwal';

const passwordInput = useTemplateRef('passwordInput');
const aberto = ref(false);
const { toastError } = useSwal();

const aoFalhar = () => {
    passwordInput.value?.focus();
    toastError('Senha incorreta. A conta não foi excluída.');
};
</script>

<template>
    <SecaoConfig
        title="Excluir conta"
        description="Apaga seu acesso ao sistema e os dados ligados a ele."
        :icon="TriangleAlert"
        tone="danger"
    >
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <p class="text-sm text-muted-foreground">
                Esta ação não pode ser desfeita. Antes de excluir, confirme que
                você não precisa mais entrar no sistema.
            </p>
            <Button
                variant="destructive"
                class="h-10 shrink-0 rounded-[10px] font-semibold"
                data-test="delete-user-button"
                @click="aberto = true"
            >
                Excluir conta
            </Button>
        </div>

        <Modal
            :open="aberto"
            eyebrow="Zona de perigo"
            title="Excluir sua conta?"
            max-width="md"
            @close="aberto = false"
        >
            <Form
                id="form-excluir-conta"
                v-bind="ProfileController.destroy.form()"
                reset-on-success
                :options="{ preserveScroll: true }"
                class="space-y-4"
                v-slot="{ errors }"
                @error="aoFalhar"
            >
                <p class="text-sm text-muted-foreground">
                    Seus dados de acesso são apagados de forma permanente.
                    Digite sua senha para confirmar.
                </p>

                <div>
                    <label class="field-label" for="password-excluir">
                        Senha
                    </label>
                    <PasswordInput
                        id="password-excluir"
                        name="password"
                        ref="passwordInput"
                        class="mt-1"
                        autocomplete="current-password"
                        placeholder="Sua senha"
                    />
                    <InputError :message="errors.password" />
                </div>
            </Form>

            <template #footer>
                <Button
                    type="button"
                    variant="secondary"
                    class="h-10 rounded-[10px] font-semibold"
                    @click="aberto = false"
                >
                    Cancelar
                </Button>
                <Button
                    type="submit"
                    form="form-excluir-conta"
                    variant="destructive"
                    class="h-10 rounded-[10px] font-semibold"
                    data-test="confirm-delete-user-button"
                >
                    Excluir conta
                </Button>
            </template>
        </Modal>
    </SecaoConfig>
</template>
