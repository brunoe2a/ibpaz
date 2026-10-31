<script setup lang="ts">
import { CalendarDays, Church, Users } from 'lucide-vue-next';

defineProps<{
    title?: string;
    description?: string;
}>();

const ano = new Date().getFullYear();
</script>

<template>
    <div class="grid min-h-svh w-full lg:grid-cols-[1.05fr_1fr]">
        <!--
            Painel de marca. Some abaixo de `lg`: em tela de celular o que
            importa e o formulario, e a marca reaparece no topo dele.

            O painel segue o tema (primario no claro, card no escuro) em vez de
            ser sempre escuro: e o que o desenho aprovado pede, e o que mantem a
            tela coerente com o resto do sistema. Toda a decoracao abaixo deriva
            dos tokens — nao ha cor cravada.
        -->
        <aside
            class="relative hidden overflow-hidden bg-primary text-primary-foreground lg:flex lg:flex-col dark:bg-card dark:text-card-foreground"
        >
            <!--
                Profundidade: dois focos de luz.

                A cor sai de `currentColor` e a intensidade do `opacity` do
                proprio elemento — nao de `color-mix` dentro do arbitrary value.
                O Tailwind nao aceita funcao aninhada ali: ele descarta o
                `color-mix` em silencio e emite a cor em opacidade total, o que
                vira um borrao cobrindo o painel. O build passa mesmo assim.

                No escuro o `text-primary` muda o `currentColor` so desta
                camada, entao o brilho vira azul sobre o card.
            -->
            <div
                class="absolute inset-0 bg-[radial-gradient(circle_at_15%_20%,currentColor,transparent_55%)] opacity-[0.18] dark:text-primary dark:opacity-[0.28]"
            />
            <div
                class="absolute inset-0 bg-[radial-gradient(circle_at_85%_85%,currentColor,transparent_50%)] opacity-[0.10] dark:text-primary dark:opacity-[0.18]"
            />

            <!-- Grade: usa currentColor, entao acompanha o tema sozinha. -->
            <div
                class="absolute inset-0 [background-image:linear-gradient(to_right,currentColor_1px,transparent_1px),linear-gradient(to_bottom,currentColor_1px,transparent_1px)] [background-size:48px_48px] opacity-[0.07]"
            />

            <!-- Halos desfocados. -->
            <div
                class="absolute -top-40 -left-40 size-[28rem] rounded-full bg-primary-foreground/10 blur-3xl dark:bg-primary/20"
            />
            <div
                class="absolute -right-32 bottom-0 size-[24rem] rounded-full bg-primary-foreground/[0.07] blur-3xl dark:bg-primary/10"
            />

            <div
                class="relative z-10 flex h-full flex-col justify-between p-12 xl:p-16"
            >
                <!--
                    Marca. O manual pede o logo com pelo menos 100 px de largura
                    na tela: aqui sobra espaço, então o símbolo entra em
                    h-32 (cerca de 105 px de largura). O logo completo só existe
                    em fundo branco, por isso não entra sobre o painel azul.
                -->
                <div class="flex flex-col items-start gap-4 self-start">
                    <img
                        src="/marca/icone-branca.png"
                        alt="Símbolo da Igreja Batista da Paz"
                        class="h-32 w-auto"
                    />
                    <p
                        class="font-display text-lg font-bold tracking-[-0.01em]"
                    >
                        Igreja Batista da Paz
                    </p>
                </div>

                <!-- Mensagem -->
                <div class="max-w-md space-y-6">
                    <span
                        class="inline-flex items-center gap-2 rounded-full border border-primary-foreground/25 bg-primary-foreground/10 px-3 py-1 text-xs font-medium dark:border-primary/30 dark:bg-primary/10"
                    >
                        <Church class="size-3.5" />
                        Sistema de gestão da igreja
                    </span>

                    <h2
                        class="font-display text-4xl leading-tight font-bold tracking-[-0.02em] text-primary-foreground/80 xl:text-[2.75rem] dark:text-card-foreground/80"
                    >
                        A vida da igreja,
                        <span
                            class="text-primary-foreground dark:text-card-foreground"
                            >reunida em um só lugar.</span
                        >
                    </h2>

                    <p
                        class="text-base leading-relaxed text-primary-foreground/80 dark:text-card-foreground/80"
                    >
                        Membros, congregações, batismos, eventos e escalas. O
                        que antes vivia em planilhas agora fica num lugar só,
                        com histórico e acesso por permissão.
                    </p>

                    <ul class="space-y-3 pt-2 text-sm">
                        <li
                            class="flex items-start gap-3 text-primary-foreground/85 dark:text-card-foreground/85"
                        >
                            <Users class="mt-0.5 size-4 shrink-0" />
                            <span>
                                Membros, congregações e departamentos num
                                cadastro único
                            </span>
                        </li>
                        <li
                            class="flex items-start gap-3 text-primary-foreground/85 dark:text-card-foreground/85"
                        >
                            <CalendarDays class="mt-0.5 size-4 shrink-0" />
                            <span>
                                Batismos, eventos e escalas de cozinha
                                organizados por data
                            </span>
                        </li>
                    </ul>
                </div>

                <!-- Rodapé -->
                <div
                    class="flex items-center justify-between text-xs text-primary-foreground/70 dark:text-card-foreground/70"
                >
                    <span>© {{ ano }} IBPaz</span>
                    <span>Acesso restrito</span>
                </div>
            </div>
        </aside>

        <!-- Área do formulário -->
        <main
            class="relative flex min-h-svh flex-col px-6 py-8 sm:px-10 md:px-12"
        >
            <!--
                Marca no celular: o logo completo (100 px ou mais de largura,
                como pede o manual) sobre um fundo branco, que é onde ele
                existe. Serve nos dois temas.
            -->
            <div class="self-start lg:hidden">
                <span
                    class="inline-flex rounded-xl bg-white p-3 ring-1 ring-border"
                >
                    <img
                        src="/marca/logo-colorida.png"
                        alt="Igreja Batista da Paz"
                        class="h-auto w-36"
                    />
                </span>
            </div>

            <div class="flex flex-1 items-center justify-center py-8">
                <div class="adm-card w-full max-w-[420px] p-6 sm:p-8">
                    <div v-if="title || description" class="mb-6">
                        <span class="adm-eyebrow">Acesso ao sistema</span>
                        <h1 v-if="title" class="adm-title mt-1.5 text-2xl">
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="mt-1.5 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>

                    <slot />
                </div>
            </div>

            <p class="text-center text-xs text-muted-foreground lg:hidden">
                © {{ ano }} IBPaz · Igreja Batista da Paz
            </p>
        </main>
    </div>
</template>
