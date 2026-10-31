<script setup lang="ts">
/**
 * Menu de 3 pontos das linhas de listagem. Toda ação de linha mora aqui, com
 * ícone e nome, em `ItemDeAcao`:
 *
 *     <MenuDeAcoes>
 *         <ItemDeAcao :icone="Eye" rotulo="Ver ficha" :href="url" />
 *         <ItemDeAcao :icone="Trash2" rotulo="Remover" destrutivo @selecionar="remover" />
 *     </MenuDeAcoes>
 *
 * O painel vai para o `body` pelo portal do reka-ui, então não é cortado pelo
 * `overflow-hidden` das tabelas. `:modal="false"` é obrigatório: o modo modal
 * trava o `pointer-events` do body, e o `Modal.vue` ou o SweetAlert aberto a
 * partir de um item nasceriam sem receber clique.
 */
import {
    DropdownMenuContent,
    DropdownMenuPortal,
    DropdownMenuRoot,
    DropdownMenuTrigger,
} from 'reka-ui';
import { MoreVertical } from 'lucide-vue-next';

withDefaults(defineProps<{ rotulo?: string }>(), { rotulo: 'Ações' });
</script>

<template>
    <DropdownMenuRoot :modal="false">
        <DropdownMenuTrigger
            :aria-label="rotulo"
            class="inline-grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors outline-none hover:bg-secondary hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/20 data-[state=open]:bg-secondary data-[state=open]:text-foreground"
        >
            <MoreVertical class="size-4" />
        </DropdownMenuTrigger>

        <DropdownMenuPortal>
            <DropdownMenuContent
                align="end"
                :side-offset="4"
                class="adm-card z-[100] min-w-[190px] p-1 shadow-lg"
            >
                <slot />
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
