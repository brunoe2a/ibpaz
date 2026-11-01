<script setup lang="ts">
/* eslint-disable vue/no-mutating-props -- o useForm e da tela; aqui so os campos */
import CongregacaoSelect from '@/components/CongregacaoSelect.vue';
import type { OpcaoCongregacao } from '@/components/CongregacaoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import { usePermissoes } from '@/composables/usePermissoes';

type Opcao = { value: string; label: string };

export type OpcoesDaTarefa = {
    tipos: Opcao[];
    prioridades: Opcao[];
    congregacoes: OpcaoCongregacao[];
    congregacao_padrao: number | null;
    responsaveis: Opcao[];
    departamentos: Opcao[];
};

defineProps<{

    form: any;
    opcoes: OpcoesDaTarefa;
    comRecorrencia?: boolean;
}>();

const { veTodasCongregacoes } = usePermissoes();

const recorrencias = [
    { value: 'semanal', label: 'Toda semana' },
    { value: 'mensal', label: 'Todo mês' },
    { value: 'anual', label: 'Todo ano' },
];
</script>

<template>
    <CampoTexto
        v-model="form.titulo"
        label="Título"
        :error="form.errors.titulo"
    />
    <CampoArea
        v-model="form.descricao"
        label="Descrição"
        :error="form.errors.descricao"
    />

    <div class="grid gap-4 sm:grid-cols-2">
        <CampoSelect
            v-model="form.tipo"
            label="Tipo"
            :opcoes="opcoes.tipos"
            :rotulo-vazio="null"
            :error="form.errors.tipo"
        />
        <CampoSelect
            v-model="form.prioridade"
            label="Prioridade"
            :opcoes="opcoes.prioridades"
            :rotulo-vazio="null"
            :error="form.errors.prioridade"
        />
        <CampoData
            v-model="form.prazo"
            label="Prazo"
            :error="form.errors.prazo"
        />
        <CampoSelect
            v-model="form.responsavel_id"
            label="Responsável"
            :opcoes="opcoes.responsaveis"
            rotulo-vazio="Ninguém ainda"
            :error="form.errors.responsavel_id"
        />
        <CampoSelect
            v-model="form.departamento_id"
            label="Departamento"
            :opcoes="opcoes.departamentos"
            rotulo-vazio="Nenhum"
            :error="form.errors.departamento_id"
        />
        <CampoSelect
            v-if="comRecorrencia"
            v-model="form.recorrencia"
            label="Repetir"
            :opcoes="recorrencias"
            rotulo-vazio="Não repete"
        />
        <div v-if="veTodasCongregacoes">
            <label class="field-label">Congregação</label>
            <CongregacaoSelect
                v-model="form.congregacao_id"
                :congregacoes="opcoes.congregacoes"
            />
        </div>
    </div>
</template>
