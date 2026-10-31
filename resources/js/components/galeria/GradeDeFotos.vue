<script setup lang="ts">
defineProps<{
    fotos: readonly { id: number; miniatura_url: string }[];
}>();

defineEmits<{ abrir: [indice: number] }>();
</script>

<template>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
        <button
            v-for="(foto, indice) in fotos"
            :key="foto.id"
            type="button"
            class="group relative aspect-square overflow-hidden rounded-[10px] bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            aria-label="Ampliar foto"
            @click="$emit('abrir', indice)"
        >
            <img
                :src="foto.miniatura_url"
                alt=""
                loading="lazy"
                class="size-full object-cover transition-transform duration-200 group-hover:scale-[1.03]"
            />
            <slot name="selo" :foto="foto" />
        </button>
    </div>
</template>
