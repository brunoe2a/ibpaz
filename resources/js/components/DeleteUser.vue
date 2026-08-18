<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

const passwordInput = useTemplateRef('passwordInput');
</script>

<template>
    <div class="space-y-6">
        <Heading
            variant="small"
            title="Excluir conta"
            description="Apaga sua conta e todos os dados ligados a ela"
        />

        <!--
            Zona de perigo: usa o token `destructive` do design system, não uma
            cor da paleta do Tailwind, para acompanhar os dois temas.
        -->
        <div
            class="space-y-4 rounded-[10px] border border-destructive/20 bg-destructive/10 p-4"
        >
            <div class="space-y-0.5 text-destructive">
                <p class="font-medium">Atenção</p>
                <p class="text-sm">Esta ação não pode ser desfeita.</p>
            </div>

            <Dialog>
                <DialogTrigger as-child>
                    <Button
                        variant="destructive"
                        data-test="delete-user-button"
                    >
                        Excluir conta
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <Form
                        v-bind="ProfileController.destroy.form()"
                        reset-on-success
                        @error="() => passwordInput?.focus()"
                        :options="{
                            preserveScroll: true,
                        }"
                        class="space-y-6"
                        v-slot="{ errors, processing, reset, clearErrors }"
                    >
                        <DialogHeader class="space-y-3">
                            <DialogTitle>
                                Tem certeza que deseja excluir sua conta?
                            </DialogTitle>
                            <DialogDescription>
                                Ao excluir a conta, todos os dados ligados a ela
                                são apagados permanentemente. Informe sua senha
                                para confirmar.
                            </DialogDescription>
                        </DialogHeader>

                        <div>
                            <!--
                                O rótulo fica só para leitor de tela: o próprio
                                título e a descrição do diálogo já dizem o que o
                                campo é, e repetir na tela seria ruído.
                            -->
                            <label for="password" class="sr-only">Senha</label>
                            <PasswordInput
                                id="password"
                                name="password"
                                ref="passwordInput"
                                placeholder="Sua senha"
                            />
                            <InputError :message="errors.password" />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button
                                    variant="secondary"
                                    @click="
                                        () => {
                                            clearErrors();
                                            reset();
                                        }
                                    "
                                >
                                    Cancelar
                                </Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-user-button"
                            >
                                Excluir conta
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
