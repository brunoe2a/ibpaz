<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import Modal from '@/components/Modal.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import { formatarData } from '@/lib/mascaras';
import portal from '@/routes/portal';

type Filho = {
    id: number;
    nome: string;
    data_nascimento: string | null;
    principal: boolean;
    sala_hoje: string | null;
    consentimento: boolean;
    autoriza_imagem: boolean;
    alergias: string | null;
    medicamentos: string | null;
    necessidades_especiais: string | null;
    responsaveis: { id: number; nome: string; pode_retirar: boolean }[];
};

export type DadosDosFilhos = {
    criancas: Filho[];
    credencial: string | null;
};

defineProps<{ dados: DadosDosFilhos }>();

const { toastError } = useSwal();

const novo = useForm({
    nome: '',
    data_nascimento: null as string | null,
    consentimento: false,
});
const cadastrando = ref(false);

function cadastrar(): void {
    novo.post(portal.filhos.store.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
        onSuccess: () => {
            cadastrando.value = false;
            novo.reset();
        },
    });
}

function trazer(): void {
    router.post(portal.filhos.trazer.url(), {}, { preserveScroll: true });
}

const emEdicao = ref<Filho | null>(null);
const form = useForm({
    alergias: null as string | null,
    medicamentos: null as string | null,
    necessidades_especiais: null as string | null,
    autoriza_imagem: false,
    consentimento: false,
});

function editar(filho: Filho): void {
    emEdicao.value = filho;
    form.alergias = filho.alergias;
    form.medicamentos = filho.medicamentos;
    form.necessidades_especiais = filho.necessidades_especiais;
    form.autoriza_imagem = filho.autoriza_imagem;
    form.consentimento = filho.consentimento;
}

function salvar(): void {
    if (emEdicao.value) {
        form.put(portal.filhos.update.url(emEdicao.value.id), {
            preserveScroll: true,
            onError: () => toastError('Confira os campos destacados.'),
            onSuccess: () => {
                emEdicao.value = null;
            },
        });
    }
}

function autorizar(
    filho: Filho,
    responsavelId: number,
    podeRetirar: boolean,
): void {
    router.put(
        portal.filhos.responsaveis.update.url({
            crianca: filho.id,
            responsavel: responsavelId,
        }),
        { pode_retirar: podeRetirar },
        { preserveScroll: true },
    );
}
</script>

<template>
    <section class="adm-card flex flex-col gap-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="adm-title text-sm">Meus filhos</h2>
            <span class="flex gap-3 text-[13px] font-medium">
                <button type="button" class="text-primary" @click="trazer">
                    Trazer da minha ficha
                </button>
                <button
                    type="button"
                    class="text-primary"
                    @click="cadastrando = true"
                >
                    Cadastrar
                </button>
            </span>
        </div>

        <article
            v-for="filho in dados.criancas"
            :key="filho.id"
            class="flex flex-col gap-2 rounded-[10px] border border-border p-3 text-sm"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <strong>{{ filho.nome }}</strong>
                <StatusTag v-if="filho.sala_hoje" tone="success">
                    Hoje: {{ filho.sala_hoje }}
                </StatusTag>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ formatarData(filho.data_nascimento) }}
            </p>
            <p
                v-if="!filho.consentimento && filho.principal"
                class="text-xs font-medium text-warning"
            >
                Falta sua autorização para completar o cadastro.
            </p>
            <template v-if="filho.principal">
                <CheckboxField
                    v-for="responsavel in filho.responsaveis"
                    :key="responsavel.id"
                    :model-value="responsavel.pode_retirar"
                    :label="`${responsavel.nome} pode retirar`"
                    @update:model-value="
                        autorizar(filho, responsavel.id, $event)
                    "
                />
                <button
                    type="button"
                    class="self-start text-[13px] font-medium text-primary"
                    @click="editar(filho)"
                >
                    Atualizar dados
                </button>
            </template>
        </article>

        <div v-if="dados.credencial" class="flex flex-col items-center gap-2">
            <img
                :src="dados.credencial"
                alt="QR Code do responsável"
                class="size-44 rounded-[10px] bg-white p-2"
            />
            <p class="text-xs text-muted-foreground">
                Mostre este código na entrada e na saída do Kid's.
            </p>
        </div>
    </section>

    <Modal
        :open="cadastrando"
        title="Cadastrar criança"
        @close="cadastrando = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="cadastrar">
            <CampoTexto
                v-model="novo.nome"
                label="Nome"
                :error="novo.errors.nome"
            />
            <CampoData
                v-model="novo.data_nascimento"
                label="Nascimento"
                :error="novo.errors.data_nascimento"
            />
            <CheckboxField
                v-model="novo.consentimento"
                label="Sou responsável e autorizo o tratamento destes dados pelo Departamento Infantil"
                :error="novo.errors.consentimento"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="novo.processing"
            >
                Cadastrar
            </button>
        </form>
    </Modal>

    <Modal
        :open="emEdicao !== null"
        title="Atualizar dados"
        :eyebrow="emEdicao?.nome"
        @close="emEdicao = null"
    >
        <form class="flex flex-col gap-4" @submit.prevent="salvar">
            <CampoArea v-model="form.alergias" label="Alergias" />
            <CampoArea v-model="form.medicamentos" label="Medicamentos" />
            <CampoArea
                v-model="form.necessidades_especiais"
                label="Necessidades especiais"
            />
            <CheckboxField
                v-model="form.autoriza_imagem"
                label="Autorizo foto da criança no cadastro"
            />
            <CheckboxField
                v-model="form.consentimento"
                label="Sou responsável e autorizo o tratamento destes dados pelo Departamento Infantil"
                :error="form.errors.consentimento"
            />
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Salvar
            </button>
        </form>
    </Modal>
</template>
