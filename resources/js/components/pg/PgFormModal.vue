<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import { useSwal } from '@/composables/useSwal';
import pg from '@/routes/pg';

type Opcao = { value: string; label: string };

export type PgEditavel = {
    id: number;
    nome: string;
    congregacao_id: number;
    regiao_id: number | null;
    publico: string;
    dia_semana: number | null;
    horario: string | null;
    anfitriao_membro_id: number | null;
    endereco: string | null;
    bairro: string | null;
    cidade: string | null;
    lat?: string | null;
    lng?: string | null;
};

const props = withDefaults(
    defineProps<{
        open: boolean;
        grupo?: PgEditavel;
        /** Congregação do novo PG; na edição vale a do próprio grupo. */
        congregacaoId?: number | null;
        regioes: Opcao[];
        publicos: Opcao[];
        membros?: Opcao[];
        /** Sem permissão de ver o endereço, os campos saem da tela e do envio. */
        veEndereco?: boolean;
    }>(),
    {
        grupo: undefined,
        congregacaoId: null,
        membros: () => [],
        veEndereco: true,
    },
);

const emit = defineEmits<{ close: [] }>();

const { toastError } = useSwal();

const DIAS = [
    'Domingo',
    'Segunda',
    'Terça',
    'Quarta',
    'Quinta',
    'Sexta',
    'Sábado',
].map((label, i) => ({ value: String(i), label }));

const texto = (valor: number | null | undefined): string | null =>
    valor != null ? String(valor) : null;

const form = useForm({
    congregacao_id: null as number | null,
    nome: '',
    regiao_id: null as string | null,
    publico: 'geral' as string | null,
    dia_semana: null as string | null,
    horario: null as string | null,
    anfitriao_membro_id: null as string | null,
    endereco: null as string | null,
    bairro: null as string | null,
    cidade: null as string | null,
    lat: null as string | null,
    lng: null as string | null,
});

const rotuloDoBotao = computed(() => {
    if (props.grupo) {
        return form.processing ? 'Salvando...' : 'Salvar alterações';
    }

    return form.processing ? 'Criando...' : 'Criar';
});

watch(
    () => props.open,
    (aberto) => {
        if (!aberto) {
            return;
        }

        const g = props.grupo;
        form.clearErrors();
        form.congregacao_id = g?.congregacao_id ?? props.congregacaoId;
        form.nome = g?.nome ?? '';
        form.regiao_id = texto(g?.regiao_id);
        form.publico = g?.publico ?? 'geral';
        form.dia_semana = texto(g?.dia_semana);
        // O banco devolve HH:MM:SS; o campo de hora trabalha com HH:MM.
        form.horario = g?.horario?.slice(0, 5) ?? null;
        form.anfitriao_membro_id = texto(g?.anfitriao_membro_id);
        form.endereco = g?.endereco ?? null;
        form.bairro = g?.bairro ?? null;
        form.cidade = g?.cidade ?? null;
        form.lat = g?.lat ?? null;
        form.lng = g?.lng ?? null;
    },
);

function salvar(): void {
    const opcoes = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toastError('Confira os campos destacados.'),
    };

    // Sem ver o endereço, o form chegaria vazio e apagaria o que está gravado.
    form.transform((dados) => {
        const enviados: Record<string, unknown> = { ...dados };

        if (!props.veEndereco) {
            delete enviados.endereco;
            delete enviados.bairro;
            delete enviados.cidade;
            delete enviados.lat;
            delete enviados.lng;
        } else {
            // Quem copia do celular em pt-BR costuma trazer vírgula no decimal.
            enviados.lat = dados.lat?.replace(',', '.') ?? null;
            enviados.lng = dados.lng?.replace(',', '.') ?? null;
        }

        if (!props.grupo) {
            delete enviados.anfitriao_membro_id;
        }

        return enviados;
    });

    if (props.grupo) {
        form.put(pg.update.url(props.grupo.id), opcoes);

        return;
    }

    form.post(pg.store.url(), opcoes);
}
</script>

<template>
    <Modal
        :open="open"
        :title="grupo ? 'Editar PG' : 'Novo PG'"
        max-width="2xl"
        @close="emit('close')"
    >
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="salvar">
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.nome"
                    label="Nome"
                    :error="form.errors.nome"
                />
            </div>
            <CampoSelect
                v-model="form.regiao_id"
                label="Região"
                :opcoes="regioes"
                rotulo-vazio="Nenhuma"
                :error="form.errors.regiao_id"
            />
            <CampoSelect
                v-model="form.publico"
                label="Público"
                :opcoes="publicos"
                :rotulo-vazio="null"
                :error="form.errors.publico"
            />
            <CampoSelect
                v-model="form.dia_semana"
                label="Dia"
                :opcoes="DIAS"
                rotulo-vazio="A definir"
                :error="form.errors.dia_semana"
            />
            <CampoTexto
                v-model="form.horario"
                label="Horário"
                type="time"
                :error="form.errors.horario"
            />
            <CampoSelect
                v-if="grupo"
                v-model="form.anfitriao_membro_id"
                label="Anfitrião"
                :opcoes="membros"
                rotulo-vazio="Nenhum"
                :error="form.errors.anfitriao_membro_id"
            />
            <template v-if="veEndereco">
                <div class="sm:col-span-2">
                    <CampoTexto
                        v-model="form.endereco"
                        label="Endereço"
                        :error="form.errors.endereco"
                    />
                </div>
                <CampoTexto
                    v-model="form.bairro"
                    label="Bairro"
                    :error="form.errors.bairro"
                />
                <CampoTexto
                    v-model="form.cidade"
                    label="Cidade"
                    :error="form.errors.cidade"
                />
                <CampoTexto
                    v-model="form.lat"
                    label="Latitude"
                    placeholder="-15.6014"
                    dica="Sem as duas coordenadas, o PG não entra no mapa."
                    :error="form.errors.lat"
                />
                <CampoTexto
                    v-model="form.lng"
                    label="Longitude"
                    placeholder="-56.0979"
                    :error="form.errors.lng"
                />
            </template>
        </form>

        <template #footer>
            <button
                type="button"
                class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                @click="emit('close')"
            >
                Cancelar
            </button>
            <button
                type="button"
                :disabled="form.processing"
                class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                @click="salvar"
            >
                {{ rotuloDoBotao }}
            </button>
        </template>
    </Modal>
</template>
