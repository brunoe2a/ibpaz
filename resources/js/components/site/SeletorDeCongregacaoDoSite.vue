<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';

/**
 * Troca a congregação aberta nas telas do site. A congregação vai em
 * `?congregacao=` e o backend valida se o usuário alcança aquela escolhida.
 * Some quando só existe uma opção.
 */
const props = defineProps<{
    congregacaoId: number;
    congregacoes: OpcaoCongregacao[];
    /** Gera a URL da própria tela já com a congregação escolhida. */
    urlDe: (congregacaoId: number) => string;
}>();

function trocar(id: number | null): void {
    if (id === null || id === props.congregacaoId) {
        return;
    }

    router.get(props.urlDe(id), {}, { preserveScroll: true });
}
</script>

<template>
    <div v-if="congregacoes.length > 1" class="w-full max-w-xs">
        <label class="field-label">Congregação</label>
        <div class="mt-1">
            <CongregacaoSelect
                :model-value="congregacaoId"
                :congregacoes="congregacoes"
                @update:model-value="trocar"
            />
        </div>
    </div>
</template>
