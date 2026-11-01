<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChefHat,
    HeartHandshake,
    Images,
    PartyPopper,
    ScanFace,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import MeusFilhos from '@/components/portal/MeusFilhos.vue';
import * as portalEbd from '@/routes/portal/ebd';
import * as portalPg from '@/routes/portal/pg';
import FalarComOPastor from '@/components/portal/FalarComOPastor.vue';
import type { DadosDoGabinete } from '@/components/portal/FalarComOPastor.vue';
import type { DadosDosFilhos } from '@/components/portal/MeusFilhos.vue';
import SecaoContribuir from '@/components/portal/SecaoContribuir.vue';
import type { DadosDeContribuir } from '@/components/portal/SecaoContribuir.vue';
import MinhasTarefas from '@/components/tarefas/MinhasTarefas.vue';
import type { TarefaResumida } from '@/components/tarefas/MinhasTarefas.vue';
import MuralDeRecados from '@/components/MuralDeRecados.vue';
import type { RecadoDoMural } from '@/components/MuralDeRecados.vue';
import PreferenciasDeComunicacao from '@/components/PreferenciasDeComunicacao.vue';
import Abas from '@/components/Abas.vue';
import type { Aba } from '@/components/Abas.vue';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import GradeDeFotos from '@/components/galeria/GradeDeFotos.vue';
import VisualizadorDeFotos from '@/components/galeria/VisualizadorDeFotos.vue';
import PageHero from '@/components/PageHero.vue';
import Paginacao from '@/components/Paginacao.vue';
import type { LinkPaginacao } from '@/components/Paginacao.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import * as portal from '@/routes/portal';
import * as fotosRoutes from '@/routes/portal/fotos';

type FotoDoPortal = {
    id: number;
    album: string | null;
    data: string | null;
    miniatura_url: string;
    grande_url: string;
};

const props = defineProps<{
    recados: RecadoDoMural[];
    tarefas: TarefaResumida[];
    agenda: {
        id: number;
        titulo: string;
        data_inicio: string;
        hora_inicio: string | null;
        local: string | null;
    }[];
    comunicacoes: { email: boolean; whatsapp: boolean };
    contribuir: DadosDeContribuir;
    filhos: DadosDosFilhos;
    gabinete: DadosDoGabinete;
    pg: {
        meus: {
            id: number;
            nome: string | null;
            dia_semana: number | null;
            horario: string | null;
            endereco: string | null;
            cidade: string | null;
            lider: string | null;
            tema: string | null;
        }[];
        lidero: { id: number; nome: string | null; papel: string }[];
        supervisiono: { id: number; nome: string }[];
    };
    ebd: {
        minhas_classes: { id: number; nome: string | null; papel: string }[];
        minha_turma: {
            classe: string | null;
            professor: string | null;
            percentual: number | null;
        }[];
    };
    membro: {
        nome: string;
        foto_url: string | null;
        congregacao_nome: string | null;
        status_rotulo: string;
        status_tom: string;
    };
    departamentos: {
        id: number;
        nome: string;
        papel: string;
        funcao: string | null;
        desde: string | null;
    }[];
    compromissos: {
        id: number;
        titulo: string;
        data_inicio: string;
        data_fim: string | null;
        hora_inicio: string | null;
        local: string | null;
        origem: string | null;
    }[];
    eventos: {
        id: number;
        nome: string;
        data_inicio: string;
        local: string | null;
        status_rotulo: string | null;
        status_tom: string | null;
        url_inscricao: string | null;
        equipes: string[];
    }[];
    escalas: {
        id: number;
        data: string;
        turno: string;
        cardapio: string | null;
        funcao: string;
    }[];
    fotos: {
        data: FotoDoPortal[];
        links: LinkPaginacao[];
        from: number | null;
        to: number | null;
        total: number;
    };
    reconhecimento: {
        autorizado: boolean;
        autorizado_em: string | null;
        pode_autorizar: boolean;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Meu portal', href: '/portal' }] },
});

const { confirmAction } = useSwal();

const abas: Aba[] = [
    { id: 'inicio', rotulo: 'Início' },
    { id: 'igreja', rotulo: 'Igreja' },
    { id: 'familia', rotulo: 'Família' },
    { id: 'servicos', rotulo: 'Pastor e oferta' },
    { id: 'fotos', rotulo: 'Fotos' },
    { id: 'conta', rotulo: 'Conta' },
];

// A paginacao das fotos recarrega a pagina: volta para a aba de onde saiu.
const aba = ref(
    new URLSearchParams(window.location.search).has('page')
        ? 'fotos'
        : 'inicio',
);

const fotoAberta = ref<number | null>(null);
const fotoAtual = computed(() =>
    fotoAberta.value === null
        ? null
        : (props.fotos.data[fotoAberta.value] ?? null),
);

async function naoSouEu(): Promise<void> {
    if (!fotoAtual.value) {
        return;
    }

    const confirmado = await confirmAction(
        'Não é você nesta foto?',
        'Ela sai do seu portal. Para retirar a foto do álbum, fale com a secretaria.',
        'Não sou eu',
    );

    if (confirmado) {
        router.post(
            fotosRoutes.naoSouEu.url(fotoAtual.value.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    fotoAberta.value = null;
                },
            },
        );
    }
}

async function alterarAutorizacao(autorizado: boolean): Promise<void> {
    const confirmado = await confirmAction(
        autorizado ? 'Autorizar o reconhecimento?' : 'Retirar a autorização?',
        autorizado
            ? 'A foto da sua ficha será usada para sugerir à equipe as fotos da galeria em que você aparece. Você pode retirar a autorização quando quiser.'
            : 'Seus dados de reconhecimento e as marcações feitas por ele serão apagados.',
        autorizado ? 'Autorizar' : 'Retirar',
    );

    if (confirmado) {
        router.put(
            portal.reconhecimentoFacial.url(),
            { autorizado },
            { preserveScroll: true },
        );
    }
}

const DIAS: Record<number, string> = {
    0: 'Domingo',
    1: 'Segunda',
    2: 'Terça',
    3: 'Quarta',
    4: 'Quinta',
    5: 'Sexta',
    6: 'Sábado',
};

function comoChegar(endereco: string, cidade: string | null): string {
    const destino = encodeURIComponent(
        [endereco, cidade].filter(Boolean).join(', '),
    );

    return `https://www.google.com/maps/search/?api=1&query=${destino}`;
}
</script>

<template>
    <Head title="Meu portal" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Olá, "
            :title-accent="membro.nome"
            description="Sua caminhada na igreja, reunida em um lugar só."
            :eyebrow="membro.congregacao_nome ?? 'Portal do membro'"
        >
            <template #actions>
                <AvatarPessoa
                    :nome="membro.nome"
                    :url="membro.foto_url"
                    :tamanho="56"
                />
            </template>
        </PageHero>

        <Abas v-model="aba" :abas="abas" />

        <div v-show="aba === 'inicio'" class="flex flex-col gap-6">
            <section
                v-if="pg.lidero.length > 0 || pg.supervisiono.length > 0"
                class="adm-card flex flex-col gap-3 p-5"
            >
                <h2 class="adm-title text-sm">Liderança de PG</h2>
                <Link
                    v-for="grupo in pg.lidero"
                    :key="grupo.id"
                    :href="portalPg.grupo.url(grupo.id)"
                    class="rounded-[10px] border border-border p-3 text-sm font-medium hover:bg-secondary"
                >
                    {{ grupo.nome }} · {{ grupo.papel }}
                </Link>
                <Link
                    v-for="regiao in pg.supervisiono"
                    :key="`r${regiao.id}`"
                    :href="portalPg.supervisao.url(regiao.id)"
                    class="rounded-[10px] border border-border p-3 text-sm font-medium hover:bg-secondary"
                >
                    Região {{ regiao.nome }}
                </Link>
            </section>

            <section
                v-if="ebd.minhas_classes.length > 0"
                class="adm-card flex flex-col gap-3 p-5"
            >
                <h2 class="adm-title text-sm">Minhas classes</h2>
                <Link
                    v-for="classe in ebd.minhas_classes"
                    :key="classe.id"
                    :href="portalEbd.classe.url(classe.id)"
                    class="rounded-[10px] border border-border p-3 text-sm font-medium hover:bg-secondary"
                >
                    {{ classe.nome }}
                </Link>
            </section>

            <MuralDeRecados :recados="recados" />
            <MinhasTarefas :tarefas="tarefas" />

            <section class="adm-card flex flex-col gap-3 p-5">
                <div class="flex items-center gap-2">
                    <CalendarDays class="size-4 text-muted-foreground" />
                    <h2 class="adm-title text-sm">Próximos compromissos</h2>
                </div>
                <p
                    v-if="compromissos.length === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Nenhum compromisso no calendário.
                </p>
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="compromisso in compromissos"
                        :key="compromisso.id"
                        class="flex flex-col text-sm"
                    >
                        {{ compromisso.titulo }}
                        <span class="text-[12.5px] text-muted-foreground">
                            {{ formatarData(compromisso.data_inicio) }}
                            <template v-if="compromisso.hora_inicio">
                                às {{ compromisso.hora_inicio.slice(0, 5) }}
                            </template>
                            <template v-if="compromisso.local">
                                · {{ compromisso.local }}
                            </template>
                            <template v-if="compromisso.origem">
                                · {{ compromisso.origem }}
                            </template>
                        </span>
                    </li>
                </ul>
            </section>

            <section
                v-if="agenda.length > 0"
                class="adm-card flex flex-col gap-3 p-5"
            >
                <h2 class="adm-title text-sm">Agenda da igreja</h2>
                <ul class="flex flex-col gap-2 text-sm">
                    <li v-for="item in agenda" :key="item.id">
                        <span class="font-mono text-xs text-muted-foreground">
                            {{ formatarData(item.data_inicio).slice(0, 5) }}
                            {{ item.hora_inicio?.slice(0, 5) }}
                        </span>
                        {{ item.titulo }}
                        <span v-if="item.local" class="text-muted-foreground">
                            · {{ item.local }}
                        </span>
                    </li>
                </ul>
            </section>
        </div>

        <div v-show="aba === 'igreja'" class="flex flex-col gap-6">
            <section
                v-if="pg.meus.length > 0"
                class="adm-card flex flex-col gap-2 p-5 text-sm"
            >
                <h2 class="adm-title text-sm">Meu PG</h2>
                <article v-for="grupo in pg.meus" :key="grupo.id">
                    <p class="font-medium">{{ grupo.nome }}</p>
                    <p class="text-muted-foreground">
                        {{ DIAS[grupo.dia_semana ?? -1] }}
                        {{ grupo.horario?.slice(0, 5) }}
                        <template v-if="grupo.lider">
                            · Líder: {{ grupo.lider }}
                        </template>
                    </p>
                    <p v-if="grupo.endereco">
                        {{ grupo.endereco }}
                        <a
                            :href="comoChegar(grupo.endereco, grupo.cidade)"
                            target="_blank"
                            rel="noopener"
                            class="text-primary"
                        >
                            Como chegar
                        </a>
                    </p>
                    <p v-if="grupo.tema">Tema da semana: {{ grupo.tema }}</p>
                </article>
            </section>

            <section
                v-if="ebd.minha_turma.length > 0"
                class="adm-card flex flex-col gap-2 p-5 text-sm"
            >
                <h2 class="adm-title text-sm">Minha turma</h2>
                <p v-for="turma in ebd.minha_turma" :key="turma.classe ?? ''">
                    {{ turma.classe }}
                    <template v-if="turma.professor">
                        , com {{ turma.professor }}</template
                    >.
                    {{
                        turma.percentual === null
                            ? 'Ainda não houve aula.'
                            : `Frequência: ${turma.percentual}%.`
                    }}
                </p>
            </section>

            <section class="adm-card flex flex-col gap-3 p-5">
                <div class="flex items-center gap-2">
                    <HeartHandshake class="size-4 text-muted-foreground" />
                    <h2 class="adm-title text-sm">Meus departamentos</h2>
                </div>
                <p
                    v-if="departamentos.length === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Você ainda não participa de nenhum departamento.
                </p>
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="departamento in departamentos"
                        :key="departamento.id"
                        class="flex items-center justify-between gap-3 text-sm"
                    >
                        <span class="flex flex-col">
                            {{ departamento.nome }}
                            <span
                                v-if="departamento.funcao"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                {{ departamento.funcao }}
                            </span>
                        </span>
                        <StatusTag
                            :tone="
                                departamento.papel === 'Líder'
                                    ? 'purple'
                                    : 'info'
                            "
                        >
                            {{ departamento.papel }}
                        </StatusTag>
                    </li>
                </ul>
            </section>

            <section class="adm-card flex flex-col gap-3 p-5">
                <div class="flex items-center gap-2">
                    <PartyPopper class="size-4 text-muted-foreground" />
                    <h2 class="adm-title text-sm">Meus eventos</h2>
                </div>
                <p
                    v-if="eventos.length === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Nenhuma inscrição em eventos.
                </p>
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="evento in eventos"
                        :key="evento.id"
                        class="flex items-center justify-between gap-3 text-sm"
                    >
                        <span class="flex flex-col">
                            <a
                                v-if="evento.url_inscricao"
                                :href="evento.url_inscricao"
                                class="text-primary hover:underline"
                            >
                                {{ evento.nome }}
                            </a>
                            <template v-else>{{ evento.nome }}</template>
                            <span class="text-[12.5px] text-muted-foreground">
                                {{ formatarData(evento.data_inicio) }}
                                <template v-if="evento.equipes.length > 0">
                                    · Equipe: {{ evento.equipes.join(', ') }}
                                </template>
                            </span>
                        </span>
                        <StatusTag
                            v-if="evento.status_rotulo"
                            :tone="evento.status_tom ?? 'neutral'"
                        >
                            {{ evento.status_rotulo }}
                        </StatusTag>
                    </li>
                </ul>
            </section>

            <section class="adm-card flex flex-col gap-3 p-5">
                <div class="flex items-center gap-2">
                    <ChefHat class="size-4 text-muted-foreground" />
                    <h2 class="adm-title text-sm">Minhas escalas na cozinha</h2>
                </div>
                <p
                    v-if="escalas.length === 0"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Você não está em nenhuma escala por enquanto.
                </p>
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="escala in escalas"
                        :key="escala.id"
                        class="flex flex-col text-sm"
                    >
                        {{ formatarData(escala.data) }} · {{ escala.turno }}
                        <span class="text-[12.5px] text-muted-foreground">
                            {{ escala.funcao }}
                            <template v-if="escala.cardapio">
                                · {{ escala.cardapio }}
                            </template>
                        </span>
                    </li>
                </ul>
            </section>
        </div>

        <div v-show="aba === 'familia'" class="flex flex-col gap-6">
            <MeusFilhos :dados="filhos" />
        </div>

        <div v-show="aba === 'servicos'" class="flex flex-col gap-6">
            <SecaoContribuir :dados="contribuir" />

            <FalarComOPastor :gabinete="gabinete" />
        </div>

        <div v-show="aba === 'fotos'" class="flex flex-col gap-6">
            <section class="flex flex-col gap-3">
                <div class="flex items-center gap-2">
                    <Images class="size-4 text-muted-foreground" />
                    <h2 class="adm-title text-sm">Minhas fotos</h2>
                </div>
                <p
                    v-if="fotos.data.length === 0"
                    class="adm-card p-5 text-[12.5px] text-muted-foreground"
                >
                    Ainda não há fotos marcadas com você.
                </p>
                <GradeDeFotos
                    v-else
                    :fotos="fotos.data"
                    @abrir="fotoAberta = $event"
                />
                <Paginacao
                    :links="fotos.links"
                    :de="fotos.from"
                    :ate="fotos.to"
                    :total="fotos.total"
                />
            </section>
        </div>

        <div v-show="aba === 'conta'" class="flex flex-col gap-6">
            <PreferenciasDeComunicacao :valores="comunicacoes" />

            <section class="adm-card flex flex-col items-start gap-2 p-5">
                <div class="flex items-center gap-2">
                    <ScanFace class="size-4 text-muted-foreground" />
                    <h2 class="adm-title text-sm">Reconhecimento nas fotos</h2>
                </div>
                <p class="text-[12.5px] text-muted-foreground">
                    <template v-if="reconhecimento.autorizado">
                        Autorizado em
                        {{ formatarData(reconhecimento.autorizado_em) }}. A foto
                        da sua ficha ajuda a equipe a encontrar você na galeria.
                    </template>
                    <template v-else-if="reconhecimento.pode_autorizar">
                        Se você autorizar, a foto da sua ficha ajuda a equipe a
                        encontrar você nas fotos da galeria. Quem confirma é
                        sempre uma pessoa, e você pode retirar a autorização
                        quando quiser.
                    </template>
                    <template v-else>
                        Para menores de idade, a autorização é dada pelo
                        responsável, na secretaria. Sem data de nascimento na
                        ficha, procure a secretaria também.
                    </template>
                </p>
                <button
                    v-if="
                        reconhecimento.autorizado ||
                        reconhecimento.pode_autorizar
                    "
                    type="button"
                    class="rounded-[10px] border border-border px-3 py-2 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="alterarAutorizacao(!reconhecimento.autorizado)"
                >
                    {{
                        reconhecimento.autorizado
                            ? 'Retirar autorização'
                            : 'Autorizar'
                    }}
                </button>
            </section>
        </div>
    </div>

    <VisualizadorDeFotos v-model:indice="fotoAberta" :fotos="fotos.data">
        <template #lateral>
            <div class="flex flex-col gap-3">
                <h3 class="adm-title text-base">{{ fotoAtual?.album }}</h3>
                <p
                    v-if="fotoAtual?.data"
                    class="text-[12.5px] text-muted-foreground"
                >
                    {{ formatarData(fotoAtual.data) }}
                </p>
                <a
                    :href="fotoAtual?.grande_url"
                    download
                    class="text-[12.5px] font-medium text-primary"
                >
                    Baixar foto
                </a>
                <button
                    type="button"
                    class="self-start text-[12.5px] font-medium text-destructive"
                    @click="naoSouEu"
                >
                    Não sou eu
                </button>
            </div>
        </template>
    </VisualizadorDeFotos>
</template>
