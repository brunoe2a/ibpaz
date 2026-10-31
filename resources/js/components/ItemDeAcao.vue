<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';
import { DropdownMenuItem } from 'reka-ui';
import { computed } from 'vue';

/**
 * Uma ação do `MenuDeAcoes`. Com `href` vira link do Inertia; com `externo`, um
 * `<a>` comum, para PDF, planilha e o que mais precisa sair do Inertia. Sem
 * `href`, avisa pelo evento `selecionar`.
 */
const props = withDefaults(
    defineProps<{
        icone: LucideIcon;
        rotulo: string;
        href?: string;
        externo?: boolean;
        destrutivo?: boolean;
        disabled?: boolean;
    }>(),
    { href: undefined, externo: false, destrutivo: false, disabled: false },
);

defineEmits<{ selecionar: [] }>();

const classe = computed(() => [
    'flex cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-[13px] font-medium outline-none transition-colors select-none data-[disabled]:pointer-events-none data-[disabled]:opacity-50',
    props.destrutivo
        ? 'text-destructive data-[highlighted]:bg-danger-soft'
        : 'text-foreground data-[highlighted]:bg-secondary',
]);
</script>

<template>
    <DropdownMenuItem v-if="href" as-child :disabled="disabled" :class="classe">
        <a v-if="externo" :href="href">
            <component :is="icone" class="size-4 shrink-0" />
            {{ rotulo }}
        </a>
        <Link v-else :href="href">
            <component :is="icone" class="size-4 shrink-0" />
            {{ rotulo }}
        </Link>
    </DropdownMenuItem>

    <DropdownMenuItem
        v-else
        :disabled="disabled"
        :class="classe"
        @select="$emit('selecionar')"
    >
        <component :is="icone" class="size-4 shrink-0" />
        {{ rotulo }}
    </DropdownMenuItem>
</template>
