<script setup lang="ts">
import { UserRound } from 'lucide-vue-next';
import { computed } from 'vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import SecaoFicha from '@/components/ficha/SecaoFicha.vue';
import { usarFicha } from '@/composables/useFichaCompartilhada';
import type { BlocoDadosPessoais, OpcoesDaFicha } from '@/types/ficha';
import { MASCARA_CEP, MASCARA_TELEFONE } from '@/types/ficha';

/**
 * Bloco "Dados Pessoais" — idêntico na ficha de membro e na de batismo.
 *
 * A ficha vem do contexto (ver `useFichaCompartilhada`), não por prop: os
 * blocos escrevem no formulário da página, e isso precisa estar declarado.
 *
 * `sexoObrigatorio` é a única fonte de verdade sobre a divergência entre as
 * duas fichas: na de membro o campo é opcional (dado que a importação não
 * traz), na de batismo continua obrigatório (a pessoa está presente). O
 * padrão `true` mantém a ficha de batismo intocada; `Membros/Form.vue` passa
 * `false`. O asterisco do rótulo do campo e o texto da descrição derivam os
 * dois desta mesma prop — não existe um segundo lugar para divergirem.
 */
const props = withDefaults(
    defineProps<{ opcoes: OpcoesDaFicha; sexoObrigatorio?: boolean }>(),
    { sexoObrigatorio: true },
);

const form = usarFicha<BlocoDadosPessoais>();

// `form.errors` é trocado a cada resposta do servidor — o computed acompanha.
const errors = computed(() => form.errors);

const descricao = computed(() =>
    props.sexoObrigatorio
        ? 'Só nome e sexo são obrigatórios — o restante pode ser completado depois.'
        : 'Só o nome é obrigatório — o restante pode ser completado depois.',
);

const rotuloSexo = computed(() => (props.sexoObrigatorio ? 'Sexo *' : 'Sexo'));
</script>

<template>
    <SecaoFicha
        id="dados-pessoais"
        titulo="Dados pessoais"
        :descricao="descricao"
        :icone="UserRound"
    >
        <div class="grid gap-4 sm:grid-cols-6">
            <div class="sm:col-span-4">
                <CampoTexto
                    v-model="form.nome"
                    label="Nome completo *"
                    autocomplete="name"
                    :error="errors.nome"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.cpf"
                    label="CPF"
                    placeholder="000.000.000-00"
                    :error="errors.cpf"
                />
            </div>

            <div class="sm:col-span-2">
                <CampoSelect
                    v-model="form.sexo"
                    :label="rotuloSexo"
                    :opcoes="opcoes.sexos"
                    :error="errors.sexo"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoSelect
                    v-model="form.estado_civil"
                    label="Estado civil"
                    :opcoes="opcoes.estados_civis"
                    :error="errors.estado_civil"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoData
                    v-model="form.data_nascimento"
                    label="Data de nascimento"
                    :error="errors.data_nascimento"
                />
            </div>

            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.natural_de"
                    label="Natural de"
                    placeholder="Cidade / UF"
                    :error="errors.natural_de"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.nome_pai"
                    label="Nome do pai"
                    :error="errors.nome_pai"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.nome_mae"
                    label="Nome da mãe"
                    :error="errors.nome_mae"
                />
            </div>

            <div class="sm:col-span-6">
                <CampoTexto
                    v-model="form.endereco"
                    label="Endereço"
                    :error="errors.endereco"
                />
            </div>

            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.bairro"
                    label="Bairro"
                    :error="errors.bairro"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.cidade"
                    label="Cidade"
                    :error="errors.cidade"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.estado"
                    label="UF"
                    maxlength="2"
                    :error="errors.estado"
                />
            </div>

            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.cep"
                    label="CEP"
                    placeholder="78000-000"
                    :mascara="MASCARA_CEP"
                    :error="errors.cep"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.telefone_residencial"
                    label="Telefone residencial"
                    placeholder="(65) 3333-4444"
                    :mascara="MASCARA_TELEFONE"
                    :error="errors.telefone_residencial"
                />
            </div>
            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.celular"
                    label="Celular"
                    placeholder="(65) 99999-8888"
                    :mascara="MASCARA_TELEFONE"
                    :error="errors.celular"
                />
            </div>

            <div class="sm:col-span-6">
                <CampoTexto
                    v-model="form.email"
                    label="E-mail"
                    type="email"
                    autocomplete="email"
                    :error="errors.email"
                />
            </div>
        </div>
    </SecaoFicha>
</template>
