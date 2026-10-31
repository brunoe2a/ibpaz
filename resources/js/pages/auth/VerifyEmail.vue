<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import AvisoDeStatus from '@/components/AvisoDeStatus.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Verificação de e-mail',
        description: 'Confirme seu e-mail pelo link que enviamos para você.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Verificação de e-mail" />

    <AvisoDeStatus
        v-if="status === 'verification-link-sent'"
        message="Enviamos um novo link de verificação para o seu e-mail."
        class="mb-5"
    />

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button
            :disabled="processing"
            class="h-10 w-full rounded-[10px] font-semibold"
        >
            <Spinner v-if="processing" />
            Reenviar e-mail de verificação
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            Sair
        </TextLink>
    </Form>
</template>
