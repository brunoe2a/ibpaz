<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePermissoes } from '@/composables/usePermissoes';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        items: NavItem[];
        label?: string;
    }>(),
    { label: 'Navegação' },
);

const { currentUrl, isCurrentUrl } = useCurrentUrl();
const { podeAlguma } = usePermissoes();

const temAcesso = (permissao?: string | string[]): boolean =>
    !permissao || podeAlguma([permissao].flat());

/**
 * Um grupo sem nenhum filho visivel some junto com os filhos — deixar o pai
 * sozinho abriria um menu vazio para quem nao pode ver nada ali dentro.
 */
const itensVisiveis = computed<NavItem[]>(() =>
    props.items
        .map((item) => ({
            ...item,
            items: item.items?.filter((sub) => temAcesso(sub.permission)),
        }))
        .filter((item) => {
            if (item.items) {
                return item.items.length > 0;
            }

            return temAcesso(item.permission);
        }),
);

const hasActiveChild = (item: NavItem): boolean =>
    item.items?.some((sub) => sub.href && isCurrentUrl(sub.href)) ?? false;

// Ficha e subtela nao estao no menu: /membros/2 pertence ao grupo de /membros.
const pertenceAoGrupo = (item: NavItem): boolean =>
    hasActiveChild(item) ||
    (item.items?.some(
        (sub) => sub.href && currentUrl.value.startsWith(`${toUrl(sub.href)}/`),
    ) ??
        false);

const grupoDaRota = (): string | undefined =>
    itensVisiveis.value.find(pertenceAoGrupo)?.title;

// So um grupo aberto por vez: entrar em rota de outra secao fecha a anterior.
const grupoAberto = ref<string | null>(grupoDaRota() ?? null);

watch(currentUrl, () => {
    const grupo = grupoDaRota();

    if (grupo) {
        grupoAberto.value = grupo;

        return;
    }

    // Rota fora do menu (ex.: /turmas-batismo/1) mantem o grupo como esta.
    const linkDireto = itensVisiveis.value.some(
        (item) => item.href && isCurrentUrl(item.href),
    );

    if (linkDireto) {
        grupoAberto.value = null;
    }
});

const isGroupOpen = (item: NavItem): boolean =>
    grupoAberto.value === item.title;

const setGroupOpen = (item: NavItem, value: boolean): void => {
    if (value) {
        grupoAberto.value = item.title;
    } else if (grupoAberto.value === item.title) {
        grupoAberto.value = null;
    }
};
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel
            class="px-3 font-mono text-[10px] font-medium tracking-[0.2em] text-sidebar-foreground/70 uppercase"
        >
            {{ label }}
        </SidebarGroupLabel>
        <SidebarMenu>
            <template v-for="item in itensVisiveis" :key="item.title">
                <Collapsible
                    v-if="item.items && item.items.length > 0"
                    as-child
                    :open="isGroupOpen(item)"
                    class="group/collapsible"
                    @update:open="(value: boolean) => setGroupOpen(item, value)"
                >
                    <SidebarMenuItem>
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton
                                :tooltip="item.title"
                                :is-active="hasActiveChild(item)"
                            >
                                <component :is="item.icon" v-if="item.icon" />
                                <span>{{ item.title }}</span>
                                <ChevronRight
                                    class="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem
                                    v-for="subItem in item.items"
                                    :key="subItem.title"
                                >
                                    <SidebarMenuSubButton
                                        as-child
                                        :is-active="
                                            subItem.href
                                                ? isCurrentUrl(subItem.href)
                                                : false
                                        "
                                    >
                                        <Link :href="subItem.href ?? '#'">
                                            <span>{{ subItem.title }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>

                <SidebarMenuItem v-else>
                    <SidebarMenuButton
                        as-child
                        :is-active="item.href ? isCurrentUrl(item.href) : false"
                        :tooltip="item.title"
                    >
                        <Link :href="item.href ?? '#'">
                            <component :is="item.icon" v-if="item.icon" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
