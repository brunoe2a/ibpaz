<script setup lang="ts">
import { CircleCheck } from 'lucide-vue-next';

/**
 * Aviso de sucesso em linha, para mensagens que o servidor devolve na própria
 * tela (link de redefinição enviado, e-mail de verificação reenviado). Usa os
 * tokens `success-soft`, então acompanha o tema escuro sozinho.
 */
defineProps<{
    message?: string | null;
}>();
</script>

<template>
    <div
        v-if="message || $slots.default"
        role="status"
        class="flex items-start gap-2.5 rounded-[10px] border border-success/25 bg-success-soft px-3.5 py-3 text-sm text-success-soft-foreground"
    >
        <CircleCheck class="mt-0.5 size-4 shrink-0" />
        <span
            ><slot>{{ message }}</slot></span
        >
    </div>
</template>
