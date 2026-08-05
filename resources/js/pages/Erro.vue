<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ShieldAlert } from 'lucide-vue-next';
import { computed } from 'vue';
import { dashboard } from '@/routes';

const props = defineProps<{ status: number }>();

const mensagens: Record<number, { titulo: string; texto: string }> = {
    403: {
        titulo: 'Acesso não autorizado',
        texto: 'Você não tem permissão para acessar esta área. Se precisar dela para o seu trabalho, fale com a secretaria ou com um administrador.',
    },
    404: {
        titulo: 'Página não encontrada',
        texto: 'O endereço acessado não existe ou o registro foi removido.',
    },
    419: {
        titulo: 'Sessão expirada',
        texto: 'Sua sessão ficou muito tempo parada. Entre novamente para continuar.',
    },
    429: {
        titulo: 'Muitas tentativas',
        texto: 'Aguarde alguns instantes antes de tentar de novo.',
    },
    500: {
        titulo: 'Erro no servidor',
        texto: 'Algo deu errado do nosso lado. A equipe técnica já pode ver o registro do erro.',
    },
    503: {
        titulo: 'Sistema em manutenção',
        texto: 'Estamos atualizando o sistema. Tente novamente em alguns minutos.',
    },
};

const conteudo = computed(
    () =>
        mensagens[props.status] ?? {
            titulo: 'Algo deu errado',
            texto: 'Não foi possível concluir a operação.',
        },
);
</script>

<template>
    <Head :title="conteudo.titulo" />

    <div class="flex min-h-[70vh] items-center justify-center p-6">
        <div
            class="adm-card flex max-w-lg flex-col items-center gap-4 p-10 text-center"
        >
            <div
                class="grid size-14 place-items-center rounded-2xl bg-danger-soft text-destructive"
            >
                <ShieldAlert class="size-7 stroke-[1.7]" />
            </div>

            <span class="adm-eyebrow">Erro {{ status }}</span>
            <h1 class="adm-title text-2xl">{{ conteudo.titulo }}</h1>
            <p class="text-sm leading-relaxed text-muted-foreground">
                {{ conteudo.texto }}
            </p>

            <Link
                :href="dashboard()"
                class="mt-2 inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
            >
                <ArrowLeft class="size-4" />
                Voltar ao início
            </Link>
        </div>
    </div>
</template>
