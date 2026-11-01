<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import ArquivoField from '@/components/ArquivoField.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import infantil from '@/routes/infantil';

type Responsavel = {
    id: number;
    nome: string;
    telefone: string | null;
    parentesco: string | null;
    principal: boolean;
    pode_retirar: boolean;
};

const props = defineProps<{
    crianca: {
        id: number;
        nome: string;
        sexo: string | null;
        data_nascimento: string | null;
        autoriza_imagem: boolean;
        alergias: string | null;
        medicamentos: string | null;
        necessidades_especiais: string | null;
        observacoes: string | null;
        consentimento_em: string | null;
        foto_url: string | null;
        responsaveis: Responsavel[];
    };
    membros: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Infantil', href: '/infantil' },
            { title: 'Crianças', href: '/infantil/criancas' },
            { title: 'Ficha', href: '#' },
        ],
    },
});

const { toastError } = useSwal();

const form = useForm({
    nome: props.crianca.nome,
    data_nascimento: props.crianca.data_nascimento,
    sexo: props.crianca.sexo,
    autoriza_imagem: props.crianca.autoriza_imagem,
    alergias: props.crianca.alergias,
    medicamentos: props.crianca.medicamentos,
    necessidades_especiais: props.crianca.necessidades_especiais,
    observacoes: props.crianca.observacoes,
    foto: null as File | null,
});

function salvar(): void {
    form.post(infantil.criancas.update.url(props.crianca.id), {
        forceFormData: true,
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
    });
}

const consentimento = useForm({ responsavel_id: null as string | null });

function consentir(): void {
    consentimento.post(infantil.criancas.consentir.url(props.crianca.id), {
        preserveScroll: true,
        onError: () => toastError('Escolha quem autorizou.'),
    });
}

const novo = useForm({
    membro_id: null as string | null,
    nome: '',
    telefone: '',
    parentesco: '',
    principal: false,
    pode_retirar: true,
});

function adicionar(): void {
    novo.post(infantil.responsaveis.store.url(props.crianca.id), {
        preserveScroll: true,
        onError: () => toastError('Escolha um membro, ou nome e telefone.'),
        onSuccess: () => novo.reset(),
    });
}

function alterar(
    responsavel: Responsavel,
    mudanca: Partial<Responsavel>,
): void {
    router.put(
        infantil.responsaveis.update.url({
            crianca: props.crianca.id,
            responsavel: responsavel.id,
        }),
        {
            principal: responsavel.principal,
            pode_retirar: responsavel.pode_retirar,
            ...mudanca,
        },
        { preserveScroll: true },
    );
}

function remover(responsavel: Responsavel): void {
    router.delete(
        infantil.responsaveis.destroy.url({
            crianca: props.crianca.id,
            responsavel: responsavel.id,
        }),
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Ficha da criança" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHero :title="crianca.nome" eyebrow="Ficha da criança">
            <template #actions>
                <StatusTag
                    :tone="crianca.consentimento_em ? 'success' : 'warning'"
                >
                    {{
                        crianca.consentimento_em
                            ? 'Autorizado'
                            : 'Sem consentimento'
                    }}
                </StatusTag>
            </template>
        </PageHero>

        <section
            v-if="!crianca.consentimento_em"
            class="adm-card flex flex-wrap items-end gap-3 p-5"
        >
            <p class="basis-full text-sm text-muted-foreground">
                Registre aqui o termo assinado por um responsável. Sem ele, o
                cadastro fica mínimo: não guardamos saúde nem imagem.
            </p>
            <div class="w-64">
                <CampoSelect
                    v-model="consentimento.responsavel_id"
                    label="Quem autorizou"
                    :opcoes="
                        crianca.responsaveis.map((r) => ({
                            value: String(r.id),
                            label: r.nome,
                        }))
                    "
                />
            </div>
            <button
                type="button"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"
                @click="consentir"
            >
                Registrar autorização
            </button>
        </section>

        <form
            class="adm-card grid gap-4 p-5 sm:grid-cols-2"
            @submit.prevent="salvar"
        >
            <img
                v-if="crianca.foto_url"
                :src="crianca.foto_url"
                alt="Foto da criança"
                class="size-28 rounded-[10px] object-cover sm:col-span-2"
            />
            <CampoTexto
                v-model="form.nome"
                label="Nome"
                :error="form.errors.nome"
            />
            <CampoData
                v-model="form.data_nascimento"
                label="Nascimento"
                :error="form.errors.data_nascimento"
            />
            <template v-if="crianca.consentimento_em">
                <CampoArea v-model="form.alergias" label="Alergias" />
                <CampoArea v-model="form.medicamentos" label="Medicamentos" />
                <CampoArea
                    v-model="form.necessidades_especiais"
                    label="Necessidades especiais"
                />
                <CampoArea v-model="form.observacoes" label="Observações" />
                <CheckboxField
                    v-model="form.autoriza_imagem"
                    label="Autoriza foto"
                    description="Tirar a autorização apaga a foto."
                />
                <div v-if="form.autoriza_imagem">
                    <label class="field-label">Foto</label>
                    <ArquivoField
                        accept="image/*"
                        class="mt-1"
                        texto="Escolher foto"
                        :selecionados="form.foto"
                        @change="
                            form.foto =
                                ($event.target as HTMLInputElement)
                                    .files?.[0] ?? null
                        "
                    />
                </div>
            </template>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                :disabled="form.processing"
            >
                Salvar
            </button>
        </form>

        <section class="adm-card flex flex-col gap-3 p-5">
            <h2 class="adm-title text-sm">Responsáveis</h2>
            <div
                v-for="responsavel in crianca.responsaveis"
                :key="responsavel.id"
                class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm"
            >
                <span>
                    <strong>{{ responsavel.nome }}</strong>
                    {{ responsavel.parentesco }} · {{ responsavel.telefone }}
                </span>
                <span class="flex flex-wrap items-center gap-4">
                    <CheckboxField
                        :model-value="responsavel.pode_retirar"
                        label="Pode retirar"
                        @update:model-value="
                            alterar(responsavel, { pode_retirar: $event })
                        "
                    />
                    <CheckboxField
                        :model-value="responsavel.principal"
                        label="Principal"
                        @update:model-value="
                            alterar(responsavel, { principal: $event })
                        "
                    />
                    <button
                        type="button"
                        class="text-destructive"
                        aria-label="Remover responsável"
                        @click="remover(responsavel)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </span>
            </div>

            <form
                class="grid gap-3 border-t border-border pt-3 sm:grid-cols-2"
                @submit.prevent="adicionar"
            >
                <CampoSelect
                    v-model="novo.membro_id"
                    label="Membro"
                    :opcoes="membros"
                    rotulo-vazio="Pessoa de fora"
                />
                <template v-if="!novo.membro_id">
                    <CampoTexto v-model="novo.nome" label="Nome" />
                    <CampoTexto v-model="novo.telefone" label="Telefone" />
                </template>
                <CampoTexto v-model="novo.parentesco" label="Parentesco" />
                <button
                    type="submit"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium sm:col-span-2"
                >
                    Adicionar responsável
                </button>
            </form>
        </section>
    </div>
</template>
