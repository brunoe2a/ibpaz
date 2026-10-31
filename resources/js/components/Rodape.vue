<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Rodape de toda tela autenticada — mesmo texto e mesma hierarquia do E2A Talk
 * (`FooterApplicationLayout.vue`), so que com os tokens do Adminator 2026 no
 * lugar das cores `slate-*` cruas: `resources/js/components` inteiro esta
 * coberto pelo `npm run check:tokens`, e cor crua ali reprova o comando.
 *
 * A versao vem do SERVIDOR (`config('app.versao')`, compartilhada em
 * `HandleInertiaRequests`), nao de uma string no componente como no E2A Talk.
 * Ali o numero e um literal no meio do template: sobe quando alguem lembra, e
 * o rodape passa a mentir sobre o que esta no ar — que e a unica pergunta que
 * ele existe para responder. Ver a nota "Politica de Versionamento" no cofre.
 */
const page = usePage();

const versao = computed(() => (page.props as { versao?: string }).versao);

// Calculado, nao escrito: um "2026" literal envelhece em silencio na virada do
// ano. Uma vez na montagem basta — o layout e persistente e ninguem deixa a
// aba aberta atravessando o reveillon esperando o rodape corrigir sozinho.
const anoAtual = new Date().getFullYear();
</script>

<template>
    <!--
        Mesmo container do conteudo (`mx-auto max-w-7xl` + o mesmo padding
        lateral) para o texto nascer alinhado com a borda esquerda dos cards,
        nao solto na largura da tela. Sem padding em cima: o bloco de conteudo
        acima ja termina com o dele.
    -->
    <footer
        class="mx-auto w-full max-w-7xl px-6 pb-6 text-center text-sm text-muted-foreground lg:px-8 lg:text-left"
    >
        © 2014 - {{ anoAtual }} Desenvolvido por
        <a
            href="https://e2adigital.com"
            target="_blank"
            rel="noopener noreferrer"
            class="font-semibold text-foreground transition-colors hover:text-primary"
        >
            E2A Soluções Digitais
        </a>
        <template v-if="versao"> - Versão {{ versao }}</template>
    </footer>
</template>
