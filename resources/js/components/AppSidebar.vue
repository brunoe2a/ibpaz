<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Baby,
    BookOpen,
    Building2,
    CalendarDays,
    Church,
    FileBarChart,
    HeartHandshake,
    Images,
    Globe,
    Landmark,
    LayoutGrid,
    Network,
    NotebookPen,
    UserRound,
    UsersRound,
    Wrench,
    Megaphone,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import * as albuns from '@/routes/albuns';
import * as campanhas from '@/routes/campanhas';
import { aniversariantes, configuracoes } from '@/routes/comunicacao';
import * as recados from '@/routes/recados';
import * as batismo from '@/routes/batismo';
import * as calendario from '@/routes/calendario';
import * as congregacoes from '@/routes/congregacoes';
import * as cozinha from '@/routes/cozinha';
import * as departamentos from '@/routes/departamentos';
import * as eventos from '@/routes/eventos';
import * as portaria from '@/routes/portaria';
import * as manutencao from '@/routes/manutencao';
import * as membros from '@/routes/membros';
import * as portal from '@/routes/portal';
import * as preCadastros from '@/routes/pre-cadastros';
import * as reconhecimentoFacial from '@/routes/reconhecimento-facial';
import * as relatorios from '@/routes/relatorios';
import site from '@/routes/site';
import ebd from '@/routes/ebd';
import financeiro from '@/routes/financeiro';
import gabinete from '@/routes/gabinete';
import infantil from '@/routes/infantil';
import patrimonio from '@/routes/patrimonio';
import pg from '@/routes/pg';
import * as tarefas from '@/routes/tarefas';
import * as transferencias from '@/routes/transferencias';
import * as usuarios from '@/routes/usuarios';
import * as visitantes from '@/routes/visitantes';
import * as conexoes from '@/routes/whatsapp/conexoes';
import type { NavItem } from '@/types';

/**
 * Menu do IBPaz. Os `href: '#'` sao modulos ainda nao entregues (Etapas 03-10);
 * cada etapa troca o `#` pela rota gerada pelo Wayfinder.
 */
const itensDeGestao: NavItem[] = [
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
                title: 'Visitantes',
                href: visitantes.index(),
                permission: 'visitantes.visualizar',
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
            {
                title: 'Tarefas',
                href: tarefas.index(),
            },
        ],
    },
    {
        title: 'Galeria',
        icon: Images,
        items: [
            {
                title: 'Álbuns',
                href: albuns.index(),
                permission: 'galeria.visualizar',
            },
            {
                title: 'Reconhecimento facial',
                href: reconhecimentoFacial.index(),
                permission: 'galeria.editar',
            },
        ],
    },
    {
        title: 'Site',
        icon: Globe,
        items: [
            {
                title: 'Configuração',
                href: site.configuracao.edit(),
                permission: 'site.visualizar',
            },
            {
                title: 'Banners',
                href: site.banners.index(),
                permission: 'site.visualizar',
            },
            {
                title: 'Liderança',
                href: site.lideranca.index(),
                permission: 'site.visualizar',
            },
        ],
    },
    {
        title: 'Gabinete',
        icon: Church,
        items: [
            {
                title: 'Agenda',
                href: gabinete.agenda(),
                permission: 'gabinete.visualizar',
            },
            {
                title: 'Atendimentos',
                href: gabinete.atendimentos.index(),
                permission: 'gabinete.visualizar',
            },
            {
                title: 'Acompanhamentos',
                href: gabinete.acompanhamentos.index(),
                permission: 'gabinete.visualizar',
            },
            {
                title: 'Meus horários',
                href: gabinete.disponibilidade(),
                permission: 'gabinete.visualizar',
            },
            {
                title: 'Agenda do gabinete',
                href: gabinete.secretaria(),
                permission: 'gabinete-agenda.visualizar',
            },
            {
                title: 'Transferir registros',
                href: gabinete.transferencia(),
                permission: 'usuarios.deletar',
            },
        ],
    },
    {
        title: 'PGs',
        icon: Network,
        items: [
            {
                title: 'Painel',
                href: pg.index(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Relatórios',
                href: pg.relatorios.index(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Participantes',
                href: pg.participantes.index(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Líderes',
                href: pg.lideres.index(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Organização',
                href: pg.organizacao(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Temas',
                href: pg.temas.index(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Árvore',
                href: pg.arvore(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Mapa',
                href: pg.mapa(),
                permission: 'pequenos-grupos.visualizar',
            },
            {
                title: 'Declarados sem vínculo',
                href: pg.declarados(),
                permission: 'pequenos-grupos.visualizar',
            },
        ],
    },
    {
        title: 'Escola Dominical',
        icon: BookOpen,
        items: [
            {
                title: 'Painel',
                href: ebd.index(),
                permission: 'ebd.visualizar',
            },
            {
                title: 'Períodos',
                href: ebd.periodos.index(),
                permission: 'ebd.visualizar',
            },
        ],
    },
    {
        title: 'Infantil',
        icon: Baby,
        items: [
            {
                title: 'Sessão do dia',
                href: infantil.index(),
                permission: 'infantil.visualizar',
            },
            {
                title: 'Crianças',
                href: infantil.criancas.index(),
                permission: 'infantil.editar',
            },
            {
                title: 'Salas',
                href: infantil.salas.index(),
                permission: 'infantil.editar',
            },
        ],
    },
    {
        title: 'Financeiro',
        icon: Landmark,
        items: [
            {
                title: 'Painel',
                href: financeiro.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Lançamentos',
                href: financeiro.lancamentos.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Contagem do culto',
                href: financeiro.contagens.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Contribuições',
                href: financeiro.contribuicoes.index(),
                permission: 'contribuicoes.visualizar',
            },
            {
                title: 'Contribuição online',
                href: financeiro.contribuicoesOnline.index(),
                permission: 'contribuicoes.visualizar',
            },
            {
                title: 'Contas a pagar',
                href: financeiro.contasPagar.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Conciliação',
                href: financeiro.conciliacao.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Orçamento',
                href: financeiro.orcamento.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Fornecedores',
                href: financeiro.fornecedores.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Exportação contábil',
                href: financeiro.exportacao.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Contas',
                href: financeiro.contas.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Plano de contas',
                href: financeiro.plano.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Fundos',
                href: financeiro.fundos.index(),
                permission: 'financeiro.visualizar',
            },
            {
                title: 'Fechamento',
                href: financeiro.fechamento.index(),
                permission: 'financeiro.visualizar',
            },
        ],
    },
    {
        title: 'Comunicação',
        icon: Megaphone,
        items: [
            {
                title: 'Campanhas',
                href: campanhas.index(),
                permission: 'comunicacao.visualizar',
            },
            {
                title: 'Recados',
                href: recados.index(),
                permission: 'comunicacao.visualizar',
            },
            {
                title: 'Aniversariantes',
                href: aniversariantes(),
                permission: 'comunicacao.visualizar',
            },
            {
                title: 'WhatsApp',
                href: conexoes.index(),
                permission: 'whatsapp.visualizar',
            },
            {
                title: 'Configurações',
                href: configuracoes(),
                permission: 'comunicacao.editar',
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
                title: 'Patrimônio',
                href: patrimonio.index(),
                permission: 'patrimonio.visualizar',
            },
            {
                title: 'Tombamento',
                href: patrimonio.tombamento(),
                permission: 'patrimonio.editar',
            },
            {
                title: 'Categorias de bens',
                href: patrimonio.categorias.index(),
                permission: 'patrimonio.editar',
            },
            {
                title: 'Cozinha (escala)',
                href: cozinha.index(),
                permission: 'cozinha.visualizar',
            },
        ],
    },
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
        // O conselho fiscal so tem o financeiro e chega aqui pelos relatorios dele.
        permission: ['relatorios.visualizar', 'financeiro.visualizar'],
    },
];

const page = usePage();

/** Quem entra só pelo portal não tem dashboard: ele redireciona para cá. */
const mainNavItems = computed<NavItem[]>(() => {
    const itens = page.props.auth?.tem_portal
        ? [
              { title: 'Meu portal', href: portal.index(), icon: UserRound },
              ...itensDeGestao,
          ]
        : itensDeGestao;

    return page.props.auth?.papel === 'membro'
        ? itens.filter((item) => item.title !== 'Dashboard')
        : itens;
});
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
            <NavMain
                :items="mainNavItems"
                :label="
                    page.props.auth?.papel === 'membro'
                        ? 'Minha igreja'
                        : 'Gestão da igreja'
                "
            />
        </SidebarContent>
    </Sidebar>
    <slot />
</template>
