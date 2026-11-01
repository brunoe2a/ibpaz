<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useLeitorDeQr } from '@/composables/useLeitorDeQr';
import patrimonio from '@/routes/patrimonio';

const props = defineProps<{
    inventario: { id: number; nome: string; status: string };
    setores: { value: string; label: string }[];
    faltam: number;
}>();

const setor = ref<string | null>(null);
const estado = ref('bom');
const faltam = ref(props.faltam);
const manual = ref('');
const aviso = ref<{ texto: string; alerta: boolean } | null>(null);
const estados = [
    { value: 'bom', label: 'Bom' },
    { value: 'regular', label: 'Regular' },
    { value: 'ruim', label: 'Ruim' },
];

let ultimo = '';
let enviando = false;

async function conferir(codigo: string): Promise<void> {
    if (enviando || codigo === ultimo) {
        return;
    }

    if (!setor.value) {
        aviso.value = { texto: 'Escolha o setor primeiro.', alerta: true };

        return;
    }

    enviando = true;

    try {
        const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
        const resposta = await fetch(
            patrimonio.inventarios.conferir.url(props.inventario.id),
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                },
                body: JSON.stringify({
                    codigo,
                    setor_id: setor.value,
                    estado: estado.value,
                }),
            },
        );
        const dados = await resposta.json();

        if (!resposta.ok) {
            aviso.value = {
                texto: dados.message ?? 'Não foi possível conferir.',
                alerta: true,
            };

            return;
        }

        ultimo = codigo;
        faltam.value = dados.faltam;
        aviso.value = {
            texto: `${dados.plaqueta} ${dados.bem}: ${dados.situacao}`,
            alerta: dados.outro_setor,
        };
    } catch {
        aviso.value = { texto: 'Sem conexão. Tente de novo.', alerta: true };
    } finally {
        enviando = false;
    }
}

const { video, lendo, erro, ligar, desligar } = useLeitorDeQr(conferir);
</script>

<template>
    <Head title="Conferência" />

    <div class="flex min-h-svh flex-col gap-3 bg-background p-4">
        <header class="flex items-center justify-between">
            <div>
                <p class="adm-eyebrow">{{ inventario.nome }}</p>
                <p class="font-display text-2xl font-semibold">
                    Faltam {{ faltam }}
                </p>
            </div>
            <Link
                :href="patrimonio.inventarios.show.url(inventario.id)"
                class="text-sm font-medium text-primary"
            >
                Sair
            </Link>
        </header>

        <div class="grid grid-cols-2 gap-3">
            <CampoSelect
                v-model="setor"
                label="Setor onde estou"
                :opcoes="setores"
                rotulo-vazio="Escolha"
            />
            <div>
                <label class="field-label">Estado</label>
                <SimpleSelect v-model="estado" :options="estados" />
            </div>
        </div>

        <video
            v-show="lendo"
            ref="video"
            class="aspect-square w-full rounded-[10px] bg-black object-cover"
            muted
            playsinline
        />

        <button
            type="button"
            class="rounded-[10px] bg-primary px-4 py-3 text-sm font-medium text-primary-foreground"
            @click="lendo ? desligar() : ligar()"
        >
            {{ lendo ? 'Parar câmera' : 'Ligar câmera' }}
        </button>
        <p v-if="erro" class="field-error">{{ erro }}</p>

        <form class="flex gap-2" @submit.prevent="conferir(manual)">
            <input
                v-model="manual"
                type="text"
                placeholder="Digite a plaqueta"
                class="field-input"
            />
            <button
                type="submit"
                class="rounded-[10px] border border-border px-3 text-sm font-medium"
            >
                Conferir
            </button>
        </form>

        <p
            v-if="aviso"
            role="status"
            class="rounded-[10px] p-3 text-sm font-medium"
            :class="
                aviso.alerta
                    ? 'bg-warning-soft text-warning'
                    : 'bg-success-soft text-success'
            "
        >
            {{ aviso.texto }}
        </p>
    </div>
</template>
