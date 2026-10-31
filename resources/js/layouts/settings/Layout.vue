<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Palette, ShieldCheck, UserRound } from 'lucide-vue-next';
import PageHero from '@/components/PageHero.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Perfil',
        href: editProfile(),
        icon: UserRound,
    },
    {
        title: 'Segurança',
        href: editSecurity(),
        icon: ShieldCheck,
    },
    {
        title: 'Aparência',
        href: editAppearance(),
        icon: Palette,
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            eyebrow="Minha conta"
            title="Configurações da "
            title-accent="sua conta"
            description="Seus dados, a segurança do acesso e o tema do sistema."
        />

        <div class="grid items-start gap-6 lg:grid-cols-[14rem_minmax(0,1fr)]">
            <!--
                No celular o menu vira uma faixa rolável na horizontal; a
                partir de `lg` fica em coluna ao lado do conteúdo.
            -->
            <nav
                class="adm-card flex gap-1 overflow-x-auto p-2 lg:flex-col lg:overflow-visible"
                aria-label="Configurações"
            >
                <Link
                    v-for="item in sidebarNavItems"
                    :key="toUrl(item.href ?? '#')"
                    :href="item.href ?? '#'"
                    :class="[
                        'flex shrink-0 items-center gap-2.5 rounded-[10px] px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors',
                        isCurrentOrParentUrl(item.href ?? '#')
                            ? 'bg-accent text-accent-foreground'
                            : 'text-muted-foreground hover:bg-secondary hover:text-foreground',
                    ]"
                >
                    <component :is="item.icon" class="size-4 shrink-0" />
                    {{ item.title }}
                </Link>
            </nav>

            <div class="flex max-w-2xl min-w-0 flex-col gap-6">
                <slot />
            </div>
        </div>
    </div>
</template>
