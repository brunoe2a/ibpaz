<script setup lang="ts">
import { KeyRound, Trash2 } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import type { Passkey } from '@/types/auth';

defineProps<{
    passkey: Passkey;
}>();

// A confirmação e a requisição ficam em ManagePasskeys (useSwal): o item só
// avisa que a pessoa quer remover.
defineEmits<{
    remove: [passkey: Passkey];
}>();
</script>

<template>
    <div
        class="flex items-center justify-between gap-3 border-b border-[color:var(--border-soft)] p-4 last:border-b-0"
    >
        <div class="flex min-w-0 items-center gap-4">
            <div
                class="grid size-10 shrink-0 place-items-center rounded-xl bg-secondary"
            >
                <KeyRound class="size-5 text-muted-foreground" />
            </div>
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2.5">
                    <p class="truncate font-medium tracking-tight">
                        {{ passkey.name }}
                    </p>
                    <span
                        v-if="passkey.authenticator"
                        class="adm-eyebrow rounded-md bg-secondary px-2 py-0.5 ring-1 ring-border ring-inset"
                    >
                        {{ passkey.authenticator }}
                    </span>
                </div>
                <p class="text-sm text-muted-foreground">
                    Cadastrada {{ passkey.created_at_diff }}
                    <template v-if="passkey.last_used_at_diff">
                        <span class="mx-1 text-muted-foreground/50">/</span>
                        Último uso {{ passkey.last_used_at_diff }}
                    </template>
                </p>
            </div>
        </div>

        <Button
            variant="ghost"
            size="sm"
            class="shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
            @click="$emit('remove', passkey)"
        >
            <Trash2 class="size-4" />
            <span class="sr-only">Remover passkey {{ passkey.name }}</span>
        </Button>
    </div>
</template>
