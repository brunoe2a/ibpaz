<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import { usePermissoes } from '@/composables/usePermissoes';
import pg from '@/routes/pg';

type Opcao = { value: string; label: string };

const props = defineProps<{
    congregacao_id: number | null;
    redes: {
        id: number;
        nome: string;
        coordenador: string | null;
        regioes: { id: number; nome: string; supervisor: string | null }[];
    }[];
    membros: Opcao[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'PGs', href: '/pgs' },
            { title: 'Organização', href: '/pgs/organizacao' },
        ],
    },
});

const { pode } = usePermissoes();

const rede = useForm({
    congregacao_id: props.congregacao_id,
    nome: '',
    coordenador_membro_id: null as string | null,
});

const regiao = useForm({
    rede_id: null as string | null,
    nome: '',
    supervisor_membro_id: null as string | null,
});

function salvarRede(): void {
    rede.post(pg.redes.store.url(), {
        preserveScroll: true,
        onSuccess: () => rede.reset('nome', 'coordenador_membro_id'),
    });
}

function salvarRegiao(): void {
    if (regiao.rede_id) {
        regiao.post(pg.regioes.store.url(Number(regiao.rede_id)), {
            preserveScroll: true,
            onSuccess: () => regiao.reset('nome', 'supervisor_membro_id'),
        });
    }
}
</script>

<template>
    <Head title="Organização dos PGs" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Organi"
            title-accent="zação"
            description="Redes, regiões, coordenadores e supervisores."
        />

        <section
            v-for="item in redes"
            :key="item.id"
            class="adm-card flex flex-col gap-2 p-5 text-sm"
        >
            <h2 class="adm-title text-sm">
                {{ item.nome }}
                <span v-if="item.coordenador" class="font-normal">
                    · {{ item.coordenador }}
                </span>
            </h2>
            <p v-for="linha in item.regioes" :key="linha.id">
                {{ linha.nome }} · Supervisor: {{ linha.supervisor ?? '—' }}
            </p>
        </section>

        <div
            v-if="pode('pequenos-grupos.cadastrar')"
            class="grid gap-6 lg:grid-cols-2"
        >
            <form
                class="adm-card flex flex-col gap-3 p-5"
                @submit.prevent="salvarRede"
            >
                <h2 class="adm-title text-sm">Nova rede</h2>
                <CampoTexto
                    v-model="rede.nome"
                    label="Nome"
                    :error="rede.errors.nome"
                />
                <CampoSelect
                    v-model="rede.coordenador_membro_id"
                    label="Coordenador"
                    :opcoes="membros"
                    rotulo-vazio="Nenhum"
                />
                <button
                    type="submit"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Criar rede
                </button>
            </form>

            <form
                class="adm-card flex flex-col gap-3 p-5"
                @submit.prevent="salvarRegiao"
            >
                <h2 class="adm-title text-sm">Nova região</h2>
                <CampoSelect
                    v-model="regiao.rede_id"
                    label="Rede"
                    :opcoes="
                        redes.map((r) => ({
                            value: String(r.id),
                            label: r.nome,
                        }))
                    "
                />
                <CampoTexto
                    v-model="regiao.nome"
                    label="Nome"
                    :error="regiao.errors.nome"
                />
                <CampoSelect
                    v-model="regiao.supervisor_membro_id"
                    label="Supervisor"
                    :opcoes="membros"
                    rotulo-vazio="Nenhum"
                />
                <button
                    type="submit"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium"
                >
                    Criar região
                </button>
            </form>
        </div>
    </div>
</template>
