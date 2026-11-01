import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    /** Grupos de menu (com `items`) nao navegam sozinhos — por isso opcional. */
    href?: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Subitens do grupo. */
    items?: NavItem[];
    /**
     * Permissao exigida para o item aparecer (ex.: `membros.visualizar`).
     * Sem ela, o item e sempre visivel. Esconder o menu e cosmetico: quem
     * protege a rota e o middleware `permission:` do lado do servidor.
     */
    permission?: string | string[];
};
