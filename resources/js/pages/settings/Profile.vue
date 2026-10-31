<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
/* @chisel-email-verification */
import { Link } from '@inertiajs/vue3';
/* @end-chisel-email-verification */
import { UserRound } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import AvisoDeStatus from '@/components/AvisoDeStatus.vue';
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import SecaoConfig from '@/components/SecaoConfig.vue';
import { Button } from '@/components/ui/button';
import { useSwal } from '@/composables/useSwal';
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

const { toastError } = useSwal();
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

const avisarErro = () =>
    toastError('Não foi possível salvar. Confira os campos destacados.');
</script>

<template>
    <Head title="Perfil" />

    <SecaoConfig
        title="Dados pessoais"
        description="Seu nome e o e-mail que você usa para entrar no sistema."
        :icon="UserRound"
    >
        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-5"
            v-slot="{ errors, processing }"
            @error="avisarErro"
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
            <div
                v-if="page.props.mustVerifyEmail && !user.email_verified_at"
                class="space-y-3"
            >
                <p class="text-sm text-muted-foreground">
                    Seu e-mail ainda não foi verificado.
                    <Link
                        :href="send()"
                        as="button"
                        class="font-medium text-primary underline decoration-primary/30 underline-offset-4 transition-colors hover:decoration-current"
                    >
                        Reenviar o e-mail de verificação
                    </Link>
                </p>

                <AvisoDeStatus
                    v-if="page.props.status === 'verification-link-sent'"
                    message="Enviamos um novo link de verificação para o seu e-mail."
                />
            </div>
            <!-- @end-chisel-email-verification -->

            <Button
                class="h-10 rounded-[10px] px-5 font-semibold"
                :disabled="processing"
                data-test="update-profile-button"
            >
                Salvar alterações
            </Button>
        </Form>
    </SecaoConfig>

    <DeleteUser />
</template>
