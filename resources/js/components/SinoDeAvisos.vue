<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from 'lucide-vue-next';
import { computed } from 'vue';
import { index } from '@/routes/avisos';

const page = usePage();
const naoLidos = computed(() => Number(page.props.avisos_nao_lidos ?? 0));
</script>

<template>
    <Link
        :href="index.url()"
        class="relative inline-grid size-9 place-items-center rounded-[10px] text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
        :aria-label="naoLidos > 0 ? `Avisos, ${naoLidos} não lidos` : 'Avisos'"
    >
        <Bell class="size-5" />
        <span
            v-if="naoLidos > 0"
            class="absolute -top-0.5 -right-0.5 grid min-w-4.5 place-items-center rounded-full bg-destructive px-1 text-[11px] leading-4.5 font-semibold text-white"
        >
            {{ naoLidos > 99 ? '99+' : naoLidos }}
        </span>
    </Link>
</template>
