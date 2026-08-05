<script setup lang="ts">
import { Church } from 'lucide-vue-next';
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground"
    >
        <Church class="size-[18px] stroke-[1.9]" />
    </div>
    <div class="ml-1 grid flex-1 text-left">
        <span
            class="truncate font-display text-sm leading-tight font-bold tracking-[-0.01em]"
        >
            IBPaz
        </span>
        <span
            class="truncate font-mono text-[9px] tracking-[0.16em] text-sidebar-foreground/70 uppercase"
        >
            Igreja Batista da Paz
        </span>
    </div>
</template>
