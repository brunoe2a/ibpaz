<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { formatarData } from '@/lib/mascaras';
import { index, show } from '@/routes/tarefas';

export type TarefaResumida = {
    id: number;
    titulo: string;
    prazo: string | null;
};

defineProps<{ tarefas: TarefaResumida[] }>();
</script>

<template>
    <section v-if="tarefas.length > 0" class="adm-card flex flex-col gap-3 p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="adm-title text-sm">Minhas tarefas</h2>
            <Link :href="index.url()" class="text-xs text-primary"
                >Ver todas</Link
            >
        </div>
        <ul class="flex flex-col gap-2 text-sm">
            <li
                v-for="tarefa in tarefas"
                :key="tarefa.id"
                class="flex items-center justify-between gap-3"
            >
                <Link :href="show.url(tarefa.id)" class="hover:text-primary">
                    {{ tarefa.titulo }}
                </Link>
                <span class="shrink-0 text-xs text-muted-foreground">
                    {{ formatarData(tarefa.prazo) }}
                </span>
            </li>
        </ul>
    </section>
</template>
