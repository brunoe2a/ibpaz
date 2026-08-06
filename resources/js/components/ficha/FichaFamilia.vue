<script setup lang="ts">
import { Baby, HeartHandshake, Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import SecaoFicha from '@/components/ficha/SecaoFicha.vue';
import InputError from '@/components/InputError.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { usarFicha } from '@/composables/useFichaCompartilhada';
import type { BlocoFamilia, OpcoesDaFicha } from '@/types/ficha';

/**
 * Bloco "Família" — cônjuge (só para casados, como na ficha física) e filhos.
 *
 * O repeater de filhos fica disponível em qualquer estado civil: mãe solteira
 * também tem filhos, e escondê-los atrás de um campo de estado civil apagaria
 * dado real da secretaria.
 */
const props = defineProps<{ opcoes: OpcoesDaFicha }>();

const form = usarFicha<BlocoFamilia>();
const errors = computed(() => form.errors);

const ehCasado = computed(() => form.estado_civil === 'casado');

const temVinculo = computed(() => form.conjuge_membro_id !== null);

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
                        empty-label="Não é membro da IBPaz"
                        placeholder="Buscar pelo nome..."
                    />
                </div>
                <p class="mt-1 text-[11.5px] text-muted-foreground">
                    Ao vincular, a ficha do cônjuge também passa a apontar para
                    esta.
                </p>
                <InputError :message="errors.conjuge_membro_id" />
            </div>

            <div class="sm:col-span-3">
                <CampoTexto
                    v-model="form.conjuge_nome"
                    label="Nome do cônjuge"
                    :dica="
                        temVinculo
                            ? 'Preenchido pelo cadastro vinculado.'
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
                    class="grid items-end gap-3 sm:grid-cols-[1fr_200px_auto]"
                >
                    <CampoTexto
                        v-model="filho.nome"
                        label="Nome"
                        :error="errors[`filhos.${indice}.nome`]"
                    />
                    <CampoData
                        v-model="filho.data_nascimento"
                        label="Nascimento"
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
            </div>
        </div>
    </SecaoFicha>
</template>
