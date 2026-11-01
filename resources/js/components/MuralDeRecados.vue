<script setup lang="ts">
import { Pin } from 'lucide-vue-next';

export type RecadoDoMural = {
    id: number;
    titulo: string;
    corpo: string;
    fixado: boolean;
    lido: boolean;
    inicio_em: string;
};

defineProps<{ recados: RecadoDoMural[] }>();
</script>

<template>
    <section v-if="recados.length > 0" class="adm-card flex flex-col gap-4 p-5">
        <p class="adm-eyebrow">Recados</p>

        <article
            v-for="recado in recados"
            :key="recado.id"
            class="border-l-2 pl-4"
            :class="recado.lido ? 'border-border' : 'border-primary'"
        >
            <h2 class="adm-title flex items-center gap-2 text-sm">
                <Pin v-if="recado.fixado" class="size-3.5 text-primary" />
                {{ recado.titulo }}
            </h2>
            <!-- Sanitizado no servidor ao gravar (TextoRico). -->
            <div class="conteudo-rico mt-1" v-html="recado.corpo" />
        </article>
    </section>
</template>
