<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Building2,
    CalendarDays,
    FileBarChart,
    HeartHandshake,
    LayoutGrid,
    NotebookPen,
    UsersRound,
    Wrench,
} from 'lucide-vue-next';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import * as batismo from '@/routes/batismo';
import * as calendario from '@/routes/calendario';
import * as congregacoes from '@/routes/congregacoes';
import * as cozinha from '@/routes/cozinha';
import * as departamentos from '@/routes/departamentos';
import * as eventos from '@/routes/eventos';
import * as portaria from '@/routes/portaria';
import * as manutencao from '@/routes/manutencao';
import * as membros from '@/routes/membros';
import * as preCadastros from '@/routes/pre-cadastros';
import * as relatorios from '@/routes/relatorios';
import * as transferencias from '@/routes/transferencias';
import * as usuarios from '@/routes/usuarios';
import type { NavItem } from '@/types';

/**
 * Menu do IBPaz. Os `href: '#'` sao modulos ainda nao entregues (Etapas 03-10);
 * cada etapa troca o `#` pela rota gerada pelo Wayfinder.
 */
const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Secretaria',
        icon: NotebookPen,
        items: [
            {
                title: 'Membros',
                href: membros.index(),
                permission: 'membros.visualizar',
            },
            {
                title: 'Pré-cadastros',
                href: preCadastros.index(),
                permission: 'pre-cadastros.visualizar',
            },
            {
                title: 'Batismo',
                href: batismo.index(),
                permission: 'batismo.visualizar',
            },
            {
                title: 'Transferências',
                href: transferencias.index(),
                permission: 'transferencias.visualizar',
            },
        ],
    },
    {
        title: 'Departamentos',
        href: departamentos.index(),
        icon: HeartHandshake,
        permission: 'departamentos.visualizar',
    },
    {
        title: 'Agenda',
        icon: CalendarDays,
        items: [
            {
                title: 'Calendário anual',
                href: calendario.index(),
                permission: 'calendario.visualizar',
            },
            {
                title: 'Eventos',
                href: eventos.index(),
                permission: 'eventos.visualizar',
            },
            {
                title: 'Portaria',
                href: portaria.index(),
                permission: 'portaria.visualizar',
            },
        ],
    },
    {
        title: 'Serviços',
        icon: Wrench,
        items: [
            {
                title: 'Manutenção',
                href: manutencao.index(),
                permission: 'manutencao.visualizar',
            },
            {
                title: 'Cozinha (escala)',
                href: cozinha.index(),
                permission: 'cozinha.visualizar',
            },
        ],
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Congregações',
        href: congregacoes.index(),
        icon: Building2,
        permission: 'congregacoes.visualizar',
    },
    {
        title: 'Usuários',
        href: usuarios.index(),
        icon: UsersRound,
        permission: 'usuarios.visualizar',
    },
    {
        title: 'Relatórios',
        href: relatorios.index(),
        icon: FileBarChart,
        permission: 'relatorios.visualizar',
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" label="Gestão da igreja" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
