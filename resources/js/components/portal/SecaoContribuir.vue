<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import InputError from '@/components/InputError.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import RadioField from '@/components/RadioField.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { formatarData, formatarMoeda } from '@/lib/mascaras';
import * as portal from '@/routes/portal';
import * as contribuicoesRoutes from '@/routes/portal/contribuicoes';

export type DadosDeContribuir = {
    tipos: { value: string; label: string }[];
    minimo: number;
    maximo: number;
    lembrete: boolean;
    historico: {
        id: number;
        data: string;
        tipo: string | null;
        valor: string;
    }[];
};

const props = defineProps<{ dados: DadosDeContribuir }>();

const form = useForm({
    tipo_id: props.dados.tipos[0]?.value ?? null,
    valor: 0,
    metodo: 'pix',
});

function contribuir(): void {
    form.post(portal.contribuir.url());
}

const lembrete = ref(props.dados.lembrete);

function alternarLembrete(ligado: boolean): void {
    lembrete.value = ligado;
    router.post(
        contribuicoesRoutes.lembrete.url(),
        { ligado },
        { preserveScroll: true },
    );
}

const anos = computed(() => {
    const porAno = new Map<string, DadosDeContribuir['historico']>();

    for (const item of props.dados.historico) {
        const ano = item.data.slice(0, 4);
        porAno.set(ano, [...(porAno.get(ano) ?? []), item]);
    }

    return [...porAno.entries()];
});
</script>

<template>
    <section class="adm-card flex flex-col gap-4 p-5">
        <h2 class="adm-title text-sm">Contribuir</h2>

        <form
            v-if="dados.tipos.length > 0"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="contribuir"
        >
            <div>
                <label class="field-label">Tipo</label>
                <SimpleSelect v-model="form.tipo_id" :options="dados.tipos" />
                <InputError :message="form.errors.tipo_id" />
            </div>
            <div>
                <label class="field-label">Valor</label>
                <MoneyInput v-model="form.valor" :error="!!form.errors.valor" />
                <InputError :message="form.errors.valor" />
            </div>
            <div class="sm:col-span-2">
                <RadioField
                    v-model="form.metodo"
                    orientation="horizontal"
                    :options="[
                        { value: 'pix', label: 'Pix' },
                        { value: 'cartao', label: 'Cartão à vista' },
                    ]"
                />
            </div>
            <button
                type="submit"
                class="rounded-[10px] bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:col-span-2"
                :disabled="form.processing"
            >
                Continuar
            </button>
        </form>

        <CheckboxField
            :model-value="lembrete"
            label="Quero um lembrete mensal"
            description="Um aviso simples, sem falar de valores."
            @update:model-value="alternarLembrete"
        />

        <div v-if="anos.length > 0" class="flex flex-col gap-3">
            <h3 class="adm-eyebrow">Minhas contribuições</h3>
            <div v-for="[ano, itens] in anos" :key="ano">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm font-medium">{{ ano }}</span>
                    <a
                        :href="contribuicoesRoutes.informe.url(Number(ano))"
                        class="text-xs text-primary"
                    >
                        Informe anual
                    </a>
                </div>
                <ul class="mt-1 flex flex-col gap-1 text-sm">
                    <li
                        v-for="item in itens"
                        :key="item.id"
                        class="flex items-center justify-between gap-3"
                    >
                        <span>
                            {{ formatarData(item.data) }} · {{ item.tipo }}
                        </span>
                        <span class="flex items-center gap-3 tabular-nums">
                            {{ formatarMoeda(item.valor) }}
                            <a
                                :href="contribuicoesRoutes.recibo.url(item.id)"
                                class="text-xs text-primary"
                            >
                                Recibo
                            </a>
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
