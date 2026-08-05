<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed, reactive } from 'vue';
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
import type { NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        items: NavItem[];
        label?: string;
    }>(),
    { label: 'Navegação' },
);

const { isCurrentUrl } = useCurrentUrl();
const { pode } = usePermissoes();

/**
 * Um grupo sem nenhum filho visivel some junto com os filhos — deixar o pai
 * sozinho abriria um menu vazio para quem nao pode ver nada ali dentro.
 */
const itensVisiveis = computed<NavItem[]>(() =>
    props.items
        .map((item) => ({
            ...item,
            items: item.items?.filter(
                (sub) => !sub.permission || pode(sub.permission),
            ),
        }))
        .filter((item) => {
            if (item.items) {
                return item.items.length > 0;
            }

            return !item.permission || pode(item.permission);
        }),
);

// Um grupo esta aberto se um filho e a rota atual (reativo a navegacao)
// OU se o usuario o abriu na mao.
const manualOpen = reactive<Record<string, boolean>>({});

const hasActiveChild = (item: NavItem): boolean =>
    item.items?.some((sub) => sub.href && isCurrentUrl(sub.href)) ?? false;

const isGroupOpen = (item: NavItem): boolean =>
    hasActiveChild(item) || manualOpen[item.title] === true;

const setGroupOpen = (item: NavItem, value: boolean): void => {
    manualOpen[item.title] = value;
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
