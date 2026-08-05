<script setup lang="ts">
import { Briefcase } from 'lucide-vue-next';
import { computed } from 'vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import SecaoFicha from '@/components/ficha/SecaoFicha.vue';
import { usarFicha } from '@/composables/useFichaCompartilhada';
import type { BlocoDadosProfissionais, OpcoesDaFicha } from '@/types/ficha';
import { MASCARA_TELEFONE } from '@/types/ficha';

/** Bloco "Dados Profissionais" — compartilhado por membro e candidato. */
defineProps<{ opcoes: OpcoesDaFicha }>();

const form = usarFicha<BlocoDadosProfissionais>();
const errors = computed(() => form.errors);
</script>

<template>
    <SecaoFicha
        id="dados-profissionais"
        titulo="Dados profissionais"
        :icone="Briefcase"
    >
        <div class="grid gap-4 sm:grid-cols-6">
            <div class="sm:col-span-3">
                <CampoTexto
                    v-model="form.ocupacao_principal"
                    label="Ocupação principal"
                    :error="errors.ocupacao_principal"
                />
            </div>
            <div class="sm:col-span-3">
                <CampoTexto
                    v-model="form.empresa"
                    label="Empresa"
                    :error="errors.empresa"
                />
            </div>

            <div class="sm:col-span-2">
                <CampoTexto
                    v-model="form.telefone_empresa"
                    label="Telefone da empresa"
                    placeholder="(65) 3333-4444"
                    :mascara="MASCARA_TELEFONE"
                    :error="errors.telefone_empresa"
                />
            </div>
            <div class="sm:col-span-4">
                <CampoTexto
                    v-model="form.endereco_empresa"
                    label="Endereço da empresa"
                    :error="errors.endereco_empresa"
                />
            </div>

            <div class="sm:col-span-2">
                <CampoSelect
                    v-model="form.escolaridade"
                    label="Escolaridade"
                    :opcoes="opcoes.escolaridades"
                    :error="errors.escolaridade"
                />
            </div>
            <div class="sm:col-span-4">
                <CampoTexto
                    v-model="form.curso_formacao"
                    label="Curso de formação"
                    :error="errors.curso_formacao"
                />
            </div>
        </div>
    </SecaoFicha>
</template>
