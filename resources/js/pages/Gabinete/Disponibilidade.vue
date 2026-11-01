<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import { useSwal } from '@/composables/useSwal';
import gabinete from '@/routes/gabinete';

defineProps<{
    faixas: {
        id: number;
        dia_semana: number;
        inicio: string;
        fim: string;
        duracao_minutos: number;
    }[];
    bloqueios: { id: number; inicio: string; fim: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Gabinete', href: '/gabinete' },
            { title: 'Meus horários', href: '#' },
        ],
    },
});

const dias = [
    'Domingo',
    'Segunda',
    'Terça',
    'Quarta',
    'Quinta',
    'Sexta',
    'Sábado',
];
const opcoesDeDia = dias.map((label, valor) => ({
    value: String(valor),
    label,
}));

const { confirmDelete, toastError } = useSwal();

const faixa = useForm({
    dia_semana: '1' as string | null,
    inicio: '14:00',
    fim: '17:00',
    duracao_minutos: '60',
});
const bloqueio = useForm({ inicio: '', fim: '' });

function salvarFaixa(): void {
    faixa.post(gabinete.faixas.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os horários.'),
    });
}

function salvarBloqueio(): void {
    bloqueio.post(gabinete.bloqueios.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira o período.'),
        onSuccess: () => bloqueio.reset(),
    });
}
</script>

<template>
    <Head title="Meus horários" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero
            title="Meus horários"
            eyebrow="Gabinete"
            description="Estes horários viram vagas no portal do membro."
        />

        <section class="adm-card flex flex-col gap-3 p-5">
            <p class="adm-eyebrow">Horários de atendimento</p>
            <div
                v-for="item in faixas"
                :key="item.id"
                class="flex items-center justify-between text-sm"
            >
                <span>
                    {{ dias[item.dia_semana] }},
                    {{ item.inicio.slice(0, 5) }} às
                    {{ item.fim.slice(0, 5) }} ({{ item.duracao_minutos }}
                    min)
                </span>
                <button
                    type="button"
                    aria-label="Remover horário"
                    class="text-destructive"
                    @click="
                        confirmDelete(
                            'O horário será removido.',
                            gabinete.faixas.destroy.url(item.id),
                        )
                    "
                >
                    <Trash2 class="size-4" />
                </button>
            </div>
            <form
                class="grid items-end gap-3 sm:grid-cols-5"
                @submit.prevent="salvarFaixa"
            >
                <CampoSelect
                    v-model="faixa.dia_semana"
                    label="Dia"
                    :opcoes="opcoesDeDia"
                    :rotulo-vazio="null"
                />
                <CampoTexto
                    v-model="faixa.inicio"
                    label="Início"
                    type="time"
                    :error="faixa.errors.inicio"
                />
                <CampoTexto
                    v-model="faixa.fim"
                    label="Fim"
                    type="time"
                    :error="faixa.errors.fim"
                />
                <CampoTexto
                    v-model="faixa.duracao_minutos"
                    label="Duração (min)"
                    type="number"
                    :error="faixa.errors.duracao_minutos"
                />
                <button
                    type="submit"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Adicionar
                </button>
            </form>
        </section>

        <section class="adm-card flex flex-col gap-3 p-5">
            <p class="adm-eyebrow">Bloqueios</p>
            <div
                v-for="item in bloqueios"
                :key="item.id"
                class="flex items-center justify-between text-sm"
            >
                <span>{{ item.inicio }} até {{ item.fim }}</span>
                <button
                    type="button"
                    aria-label="Remover bloqueio"
                    class="text-destructive"
                    @click="
                        confirmDelete(
                            'O bloqueio será removido.',
                            gabinete.bloqueios.destroy.url(item.id),
                        )
                    "
                >
                    <Trash2 class="size-4" />
                </button>
            </div>
            <form
                class="grid items-end gap-3 sm:grid-cols-3"
                @submit.prevent="salvarBloqueio"
            >
                <CampoTexto
                    v-model="bloqueio.inicio"
                    label="Início"
                    type="datetime-local"
                    :error="bloqueio.errors.inicio"
                />
                <CampoTexto
                    v-model="bloqueio.fim"
                    label="Fim"
                    type="datetime-local"
                    :error="bloqueio.errors.fim"
                />
                <button
                    type="submit"
                    class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                >
                    Bloquear
                </button>
            </form>
        </section>
    </div>
</template>
