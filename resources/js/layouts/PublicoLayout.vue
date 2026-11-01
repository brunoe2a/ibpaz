<script setup lang="ts">
/**
 * Moldura das telas públicas do pré-cadastro (identificação, ficha, recibo).
 *
 * Não lê nada de `auth`, não monta sidebar nem menu de usuário — quem abre
 * este link nunca fez login e não vai fazer. Os tokens (cor, radius,
 * tipografia) e os componentes (`AppLogo`, `AppearanceTabs`) são os mesmos
 * do resto do Adminator 2026; só a moldura é diferente do `AuthSplitLayout`,
 * porque a ficha tem campo demais para o painel de duas colunas do login.
 *
 * Sem `titulo`/`descricao` como prop: a "Ficha" precisa mostrar uma
 * descrição que muda com a etapa do formulário (reativa), e uma prop estática
 * de layout não acompanharia isso. Por isso cada página monta o próprio
 * cabeçalho dentro do slot, e este layout cuida só da moldura (cabeçalho com
 * logo/tema, área de conteúdo e rodapé).
 */
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import AppLogo from '@/components/AppLogo.vue';

const page = usePage();

const ehGaleria = computed(() => page.component.startsWith('Publico/Galeria'));

const finalidade = computed(() => {
    if (page.component.startsWith('Publico/Evento')) {
        return 'a inscrição neste evento';
    }

    return page.component.startsWith('Publico/Contribuicao')
        ? 'registrar sua contribuição'
        : 'o cadastro de membros';
});
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background">
        <header class="border-b border-border">
            <div
                class="mx-auto flex items-center justify-between gap-3 px-4 py-4 sm:px-6"
                :class="ehGaleria ? 'max-w-6xl' : 'max-w-3xl'"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <AppLogo />
                </div>
                <AppearanceTabs compacto class="shrink-0" />
            </div>
        </header>

        <main
            class="mx-auto w-full flex-1 px-4 py-10 sm:px-6"
            :class="ehGaleria ? 'max-w-6xl' : 'max-w-3xl'"
        >
            <slot />
        </main>

        <footer
            v-if="!ehGaleria"
            class="mx-auto w-full max-w-3xl px-4 pb-10 text-xs text-muted-foreground sm:px-6"
        >
            Seus dados são usados apenas para {{ finalidade }} da Igreja Batista
            da Paz e ficam sob responsabilidade da secretaria. Em caso de
            dúvida, procure a secretaria da igreja.
        </footer>
    </div>
</template>
