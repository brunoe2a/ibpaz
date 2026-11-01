<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import CheckboxField from '@/components/CheckboxField.vue';
import { comunicacoes } from '@/routes/portal';

const props = defineProps<{ valores: { email: boolean; whatsapp: boolean } }>();

const form = useForm({ ...props.valores });

function salvar(): void {
    form.put(comunicacoes.url(), { preserveScroll: true });
}
</script>

<template>
    <section class="adm-card flex flex-col gap-3 p-5">
        <h2 class="adm-title text-sm">Comunicações</h2>
        <p class="text-[13px] text-muted-foreground">
            Escolha como a igreja pode falar com você. Avisos sobre sua
            inscrição ou senha continuam chegando.
        </p>

        <CheckboxField
            v-model="form.email"
            label="Receber e-mails da igreja"
            @update:model-value="salvar"
        />
        <CheckboxField
            v-model="form.whatsapp"
            label="Receber mensagens no WhatsApp"
            @update:model-value="salvar"
        />
    </section>
</template>
