<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
/* @chisel-email-verification */
import { Link } from '@inertiajs/vue3';
/* @end-chisel-email-verification */
import { computed, ref } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { edit } from '@/routes/profile';
/* @chisel-email-verification */
import { send } from '@/routes/verification';
/* @end-chisel-email-verification */

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Perfil',
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

/**
 * Estado local em vez de `:value` no input.
 *
 * Com input nativo, `:value` reaplica o valor a cada render — se o formulário
 * voltasse com erro de validação, o que a pessoa digitou seria descartado e o
 * campo voltaria ao valor salvo. O `<Form>` do Inertia lê o campo pelo `name`,
 * então o `v-model` num ref preserva a edição. Mesmo padrão do ResetPassword.
 */
const nome = ref(user.value.name);
const email = ref(user.value.email);
</script>

<template>
    <Head title="Perfil" />

    <h1 class="sr-only">Configurações de perfil</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Perfil"
            description="Atualize seu nome e endereço de e-mail"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-5"
            v-slot="{ errors, processing }"
        >
            <div>
                <label class="field-label" for="name">Nome</label>
                <input
                    id="name"
                    type="text"
                    name="name"
                    class="field-input mt-1"
                    v-model="nome"
                    required
                    autocomplete="name"
                    placeholder="Nome completo"
                />
                <InputError :message="errors.name" />
            </div>

            <div>
                <label class="field-label" for="email">E-mail</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    class="field-input mt-1"
                    v-model="email"
                    required
                    autocomplete="username"
                    placeholder="nome@exemplo.com.br"
                />
                <InputError :message="errors.email" />
            </div>

            <!-- @chisel-email-verification -->
            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                <p class="text-sm text-muted-foreground">
                    Seu e-mail ainda não foi verificado.
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-border underline-offset-4 transition-colors hover:decoration-current"
                    >
                        Clique aqui para reenviar o e-mail de verificação.
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-success"
                >
                    Enviamos um novo link de verificação para o seu e-mail.
                </div>
            </div>
            <!-- @end-chisel-email-verification -->

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-profile-button"
                >
                    Salvar
                </Button>
            </div>
        </Form>
    </div>

    <DeleteUser />
</template>
