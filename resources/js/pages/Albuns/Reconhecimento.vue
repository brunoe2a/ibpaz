<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { LoaderCircle, ScanFace } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import AvatarPessoa from '@/components/AvatarPessoa.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import { postar } from '@/lib/galeria/requisicoes';
import { encontrarRostos } from '@/lib/galeria/rostos';
import * as reconhecimentoRoutes from '@/routes/reconhecimento-facial';

type Membro = {
    id: number;
    nome: string;
    tem_foto: boolean;
    preparado: boolean;
    foto_url: string | null;
};

const props = defineProps<{ membros: Membro[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Galeria', href: '/albuns' },
            { title: 'Reconhecimento facial', href: '/reconhecimento-facial' },
        ],
    },
});

const { toastInfo } = useSwal();

const pendentes = computed(() =>
    props.membros.filter((m) => m.tem_foto && !m.preparado),
);
const preparados = computed(
    () => props.membros.filter((m) => m.preparado).length,
);
const semFoto = computed(() => props.membros.filter((m) => !m.tem_foto).length);

const preparando = ref(false);
const feitos = ref(0);
const problemas = reactive<Record<number, string>>({});

/** O descritor sai da foto da ficha, então a foto precisa ter um rosto só. */
async function prepararMembro(membro: Membro): Promise<void> {
    const imagem = await (await fetch(membro.foto_url as string)).blob();
    const rostos = await encontrarRostos(imagem);

    if (rostos.length !== 1) {
        problemas[membro.id] =
            rostos.length === 0
                ? 'Nenhum rosto encontrado na foto da ficha.'
                : 'Mais de um rosto na foto da ficha.';

        return;
    }

    const resposta = await postar(reconhecimentoRoutes.rosto.url(membro.id), {
        descritor: rostos[0].descritor,
    });

    if (!resposta.ok) {
        problemas[membro.id] = 'Não foi possível salvar.';
    }
}

async function preparar(): Promise<void> {
    preparando.value = true;
    feitos.value = 0;

    for (const membro of pendentes.value) {
        try {
            await prepararMembro(membro);
        } catch {
            problemas[membro.id] = 'Não foi possível analisar a foto.';
        }

        feitos.value++;
    }

    preparando.value = false;
    toastInfo('Preparação concluída.');
    router.reload({ only: ['membros'] });
}
</script>

<template>
    <Head title="Reconhecimento facial" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Reconhecimento "
            title-accent="facial"
            description="Só entram aqui os membros com autorização registrada na ficha. A foto é analisada neste navegador e o servidor guarda apenas o descritor, cifrado."
            eyebrow="Galeria"
        >
            <template #actions>
                <button
                    type="button"
                    :disabled="preparando || pendentes.length === 0"
                    class="inline-flex items-center gap-2 rounded-[10px] bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    @click="preparar"
                >
                    <LoaderCircle
                        v-if="preparando"
                        class="size-4 animate-spin"
                    />
                    <ScanFace v-else class="size-4" />
                    {{
                        preparando
                            ? `Preparando ${feitos} de ${pendentes.length}...`
                            : 'Preparar rostos'
                    }}
                </button>
            </template>
        </PageHero>

        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard
                label="Preparados"
                :value="String(preparados)"
                :icon="ScanFace"
                tone="success"
            />
            <StatCard
                label="A preparar"
                :value="String(pendentes.length)"
                :icon="ScanFace"
                tone="warning"
            />
            <StatCard
                label="Sem foto na ficha"
                :value="String(semFoto)"
                :icon="ScanFace"
                tone="danger"
            />
        </div>

        <section class="adm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Membro</th>
                            <th class="text-right">Situação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="membros.length === 0">
                            <td
                                colspan="2"
                                class="py-8 text-center text-muted-foreground"
                            >
                                Nenhum membro autorizou ainda. A autorização é
                                registrada na ficha de cada um.
                            </td>
                        </tr>
                        <tr v-for="membro in membros" :key="membro.id">
                            <td>
                                <span class="flex items-center gap-2.5">
                                    <AvatarPessoa :nome="membro.nome" />
                                    {{ membro.nome }}
                                </span>
                            </td>
                            <td class="text-right">
                                <StatusTag
                                    v-if="problemas[membro.id]"
                                    tone="danger"
                                >
                                    {{ problemas[membro.id] }}
                                </StatusTag>
                                <StatusTag
                                    v-else-if="membro.preparado"
                                    tone="success"
                                >
                                    Preparado
                                </StatusTag>
                                <StatusTag
                                    v-else-if="membro.tem_foto"
                                    tone="warning"
                                >
                                    A preparar
                                </StatusTag>
                                <StatusTag v-else tone="neutral"
                                    >Sem foto</StatusTag
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
