<script setup lang="ts">
import {
    Baby,
    HeartHandshake,
    Link2,
    Plus,
    Trash2,
    UserPlus,
} from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import SecaoFicha from '@/components/ficha/SecaoFicha.vue';
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { usarFicha } from '@/composables/useFichaCompartilhada';
import { MASCARA_TELEFONE } from '@/types/ficha';
import type { BlocoFamilia, FilhoDaFicha, OpcoesDaFicha } from '@/types/ficha';

/**
 * Bloco "Família" — cônjuge (só para casados, como na ficha física) e filhos.
 *
 * O repeater de filhos fica disponível em qualquer estado civil: mãe solteira
 * também tem filhos, e escondê-los atrás de um campo de estado civil apagaria
 * dado real da secretaria.
 */
const props = defineProps<{
    opcoes: OpcoesDaFicha;
    /** Ficha de membro: cônjuge digitado e filho maior viram fichas próprias. */
    cadastraFamiliares?: boolean;
}>();

/** A partir desta idade o filho pode ganhar ficha própria de membro. */
const IDADE_PARA_CADASTRO = 15;

const form = usarFicha<BlocoFamilia>();
const errors = computed(() => form.errors);

const ehCasado = computed(() => form.estado_civil === 'casado');

const temVinculo = computed(() => form.conjuge_membro_id !== null);

const nomeInicialDoConjuge = (form.conjuge_nome ?? '').trim();

const conjugeSeraCadastrado = computed(() => {
    const nome = (form.conjuge_nome ?? '').trim();

    return (
        props.cadastraFamiliares &&
        !temVinculo.value &&
        !form.conjuge_nao_membro &&
        nome !== '' &&
        nome !== nomeInicialDoConjuge
    );
});

/**
 * O select trabalha com string; a ficha guarda o id como número.
 *
 * Ao vincular, o nome escrito à mão é substituído pelo do cadastro — deixar os
 * dois divergindo é o que este item veio resolver.
 */
const conjugeVinculado = computed({
    get: () =>
        form.conjuge_membro_id === null ? '' : String(form.conjuge_membro_id),
    set: (valor: string) => {
        form.conjuge_membro_id = valor === '' ? null : Number(valor);

        const escolhido = props.opcoes.membros.find((m) => m.value === valor);

        if (escolhido) {
            form.conjuge_nome = escolhido.label;
        }
    },
});

function adicionarFilho(): void {
    form.filhos.push({ nome: '', data_nascimento: null });
}

function idade(nascimento: string | null): number | null {
    if (!nascimento) {
        return null;
    }

    const data = new Date(`${nascimento}T12:00:00`);
    const hoje = new Date();
    const fezAniversario =
        hoje.getMonth() > data.getMonth() ||
        (hoje.getMonth() === data.getMonth() &&
            hoje.getDate() >= data.getDate());

    return hoje.getFullYear() - data.getFullYear() - (fezAniversario ? 0 : 1);
}

function podeVirarMembro(filho: FilhoDaFicha): boolean {
    return (
        props.cadastraFamiliares === true &&
        !filho.filho_membro_id &&
        !filho.nao_membro &&
        (idade(filho.data_nascimento) ?? 0) >= IDADE_PARA_CADASTRO
    );
}

const filhoEmCadastro = ref<FilhoDaFicha | null>(null);
const rascunho = reactive({
    nome: '' as string | null,
    sexo: null as string | null,
    celular: null as string | null,
    email: null as string | null,
});

function abrirCadastro(filho: FilhoDaFicha): void {
    rascunho.nome = filho.nome;
    rascunho.sexo = filho.cadastro?.sexo ?? null;
    rascunho.celular = filho.cadastro?.celular ?? null;
    rascunho.email = filho.cadastro?.email ?? null;
    filhoEmCadastro.value = filho;
}

function definirNascimento(filho: FilhoDaFicha, valor: string | null): void {
    filho.data_nascimento = valor;

    if (podeVirarMembro(filho) && !filho.cadastro) {
        abrirCadastro(filho);
    }
}

function marcarNaoMembro(filho: FilhoDaFicha, marcado: boolean): void {
    filho.nao_membro = marcado;

    if (marcado) {
        filho.cadastro = null;
    }
}

function fecharComoNaoMembro(): void {
    if (filhoEmCadastro.value) {
        marcarNaoMembro(filhoEmCadastro.value, true);
    }

    filhoEmCadastro.value = null;
}

function confirmarCadastro(): void {
    const filho = filhoEmCadastro.value;

    if (!filho) {
        return;
    }

    filho.nome = rascunho.nome ?? '';
    filho.cadastro = {
        sexo: rascunho.sexo,
        celular: rascunho.celular,
        email: rascunho.email,
    };
    filhoEmCadastro.value = null;
}

function removerFilho(indice: number): void {
    form.filhos.splice(indice, 1);
}
</script>

<template>
    <SecaoFicha
        id="familia"
        titulo="Família"
        descricao="Os dados do cônjuge só são pedidos para quem está casado — igual à ficha impressa."
        :icone="HeartHandshake"
    >
        <div v-if="ehCasado" class="grid gap-4 sm:grid-cols-6">
            <!--
                Cônjuge que também é da igreja vira vínculo, não texto: mudou o
                nome no cadastro dele, muda aqui. Quem não é membro continua
                sendo escrito à mão, no campo ao lado.
            -->
            <div class="sm:col-span-3">
                <label class="field-label">Cônjuge cadastrado na igreja</label>
                <div class="mt-1">
                    <SearchableSelect
                        v-model="conjugeVinculado"
                        :options="opcoes.membros"
                        allow-empty
                        :empty-label="
                            cadastraFamiliares
                                ? 'Cadastrar pelo nome ao lado'
                                : 'Não é membro da IBPaz'
                        "
                        placeholder="Buscar pelo nome..."
                    />
                </div>
                <p class="mt-1 text-[11.5px] text-muted-foreground">
                    Ao vincular, a ficha do cônjuge também passa a apontar para
                    esta.
                </p>
                <InputError :message="errors.conjuge_membro_id" />
                <div v-if="cadastraFamiliares && !temVinculo" class="mt-3">
                    <CheckboxField
                        :model-value="form.conjuge_nao_membro ?? false"
                        @update:model-value="form.conjuge_nao_membro = $event"
                        label="Não é membro"
                        description="O nome fica só nesta ficha, sem cadastrar o cônjuge."
                    />
                </div>
            </div>

            <div class="sm:col-span-3">
                <CampoTexto
                    v-model="form.conjuge_nome"
                    label="Nome do cônjuge"
                    :dica="
                        temVinculo
                            ? 'Preenchido pelo cadastro vinculado.'
                            : conjugeSeraCadastrado
                              ? 'Ao salvar, esta pessoa vira membro e fica vinculada.'
                              : undefined
                    "
                    :desabilitado="temVinculo"
                    :error="errors.conjuge_nome"
                />
            </div>
            <div class="sm:col-span-3">
                <CampoTexto
                    v-model="form.conjuge_profissao"
                    label="Profissão do cônjuge"
                    :error="errors.conjuge_profissao"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoSelect
                    v-model="form.conjuge_escolaridade"
                    label="Escolaridade do cônjuge"
                    :opcoes="opcoes.escolaridades"
                    :error="errors.conjuge_escolaridade"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.conjuge_religiao"
                    label="Religião do cônjuge"
                    :error="errors.conjuge_religiao"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoData
                    v-model="form.data_casamento"
                    label="Data do casamento"
                    :error="errors.data_casamento"
                />
            </div>
        </div>

        <p
            v-else
            class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
        >
            Os campos de cônjuge aparecem quando o estado civil for
            <strong class="text-foreground">Casado(a)</strong>.
        </p>

        <!-- Filhos -->
        <div class="mt-6">
            <div class="mb-3 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <Baby class="size-4 text-muted-foreground" />
                    <span class="field-label">Filhos</span>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="adicionarFilho"
                >
                    <Plus class="size-3.5" />
                    Adicionar filho
                </button>
            </div>

            <div
                v-if="form.filhos.length === 0"
                class="rounded-[10px] border border-dashed border-border px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                Nenhum filho cadastrado.
            </div>

            <div v-else class="flex flex-col gap-3">
                <div
                    v-for="(filho, indice) in form.filhos"
                    :key="indice"
                    class="flex flex-col gap-1.5"
                >
                    <div
                        class="grid items-end gap-3 sm:grid-cols-[1fr_200px_auto]"
                    >
                        <CampoTexto
                            v-model="filho.nome"
                            label="Nome"
                            :error="errors[`filhos.${indice}.nome`]"
                        />
                        <CampoData
                            :model-value="filho.data_nascimento"
                            label="Nascimento"
                            @update:model-value="
                                definirNascimento(filho, $event)
                            "
                            :error="errors[`filhos.${indice}.data_nascimento`]"
                        />
                        <button
                            type="button"
                            title="Remover filho"
                            class="mb-0.5 grid size-[38px] place-items-center rounded-[10px] border border-border text-muted-foreground transition-colors hover:bg-danger-soft hover:text-destructive"
                            @click="removerFilho(indice)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </div>

                    <CheckboxField
                        v-if="
                            cadastraFamiliares &&
                            !filho.filho_membro_id &&
                            (idade(filho.data_nascimento) ?? 0) >=
                                IDADE_PARA_CADASTRO
                        "
                        :model-value="filho.nao_membro ?? false"
                        label="Não é membro"
                        @update:model-value="marcarNaoMembro(filho, $event)"
                    />

                    <p
                        v-if="filho.filho_membro_id"
                        class="inline-flex items-center gap-1.5 text-[12px] font-medium text-success"
                    >
                        <Link2 class="size-3.5" />
                        Membro vinculado
                    </p>
                    <button
                        v-else-if="podeVirarMembro(filho)"
                        type="button"
                        class="inline-flex items-center gap-1.5 self-start text-[12px] font-medium text-primary"
                        @click="abrirCadastro(filho)"
                    >
                        <UserPlus class="size-3.5" />
                        {{
                            filho.cadastro
                                ? 'Será cadastrado ao salvar. Editar dados'
                                : 'Cadastrar como membro'
                        }}
                    </button>
                </div>
            </div>
        </div>

        <Modal
            :open="filhoEmCadastro !== null"
            title="Cadastrar filho como membro"
            eyebrow="A partir de 15 anos"
            @close="filhoEmCadastro = null"
        >
            <div class="flex flex-col gap-4">
                <p class="text-[13px] text-muted-foreground">
                    A ficha nasce ao salvar esta, na mesma congregação e já
                    vinculada. O resto pode ser completado depois.
                </p>
                <CampoTexto v-model="rascunho.nome" label="Nome" />
                <CampoSelect
                    v-model="rascunho.sexo"
                    label="Sexo"
                    :opcoes="opcoes.sexos"
                />
                <CampoTexto
                    v-model="rascunho.celular"
                    label="Celular"
                    placeholder="(65) 99999-8888"
                    :mascara="MASCARA_TELEFONE"
                />
                <CampoTexto
                    v-model="rascunho.email"
                    label="E-mail"
                    type="email"
                />
            </div>

            <template #footer>
                <button
                    type="button"
                    class="rounded-[10px] border border-border px-4 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
                    @click="fecharComoNaoMembro"
                >
                    Não é membro
                </button>
                <button
                    type="button"
                    :disabled="!rascunho.nome?.trim()"
                    class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    @click="confirmarCadastro"
                >
                    Cadastrar ao salvar
                </button>
            </template>
        </Modal>
    </SecaoFicha>
</template>
