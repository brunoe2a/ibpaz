<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import RadioField from '@/components/RadioField.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import { formatarMoeda } from '@/lib/mascaras';
import * as contribuicao from '@/routes/contribuicao';

defineOptions({ layout: PublicoLayout });

const props = defineProps<{
    tipos: { value: string; label: string }[];
    minimo: number;
    maximo: number;
    texto: string | null;
    aceita_cartao: boolean;
}>();

const querRecibo = ref(false);
const souMembro = ref(false);

const form = useForm({
    tipo_id: props.tipos[0]?.value ?? null,
    valor: 0,
    metodo: 'pix',
    nome: '',
    email: '',
    cpf: '',
    data_nascimento: null as string | null,
    consentimento: false,
    site: '',
});

function enviar(): void {
    form.post(contribuicao.iniciar.url());
}
</script>

<template>
    <Head title="Contribuir">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <section class="adm-card space-y-5 p-6">
        <div>
            <h1 class="adm-title text-xl">Contribuir</h1>
            <p v-if="texto" class="mt-2 text-sm text-muted-foreground">
                {{ texto }}
            </p>
        </div>

        <form class="space-y-4" @submit.prevent="enviar">
            <div>
                <label class="field-label">Tipo</label>
                <SimpleSelect v-model="form.tipo_id" :options="tipos" />
                <InputError :message="form.errors.tipo_id" />
            </div>

            <div>
                <label class="field-label">Valor</label>
                <MoneyInput v-model="form.valor" :error="!!form.errors.valor" />
                <p class="mt-1 text-xs text-muted-foreground">
                    De {{ formatarMoeda(minimo) }} a
                    {{ formatarMoeda(maximo) }}.
                </p>
                <InputError :message="form.errors.valor" />
            </div>

            <div>
                <label class="field-label">Forma</label>
                <RadioField
                    v-model="form.metodo"
                    orientation="horizontal"
                    :options="[
                        { value: 'pix', label: 'Pix' },
                        ...(aceita_cartao
                            ? [{ value: 'cartao', label: 'Cartão à vista' }]
                            : []),
                    ]"
                    :error="form.errors.metodo"
                />
            </div>

            <!-- Campo que só robô preenche. -->
            <input
                v-model="form.site"
                type="text"
                tabindex="-1"
                autocomplete="off"
                aria-hidden="true"
                class="absolute -left-[9999px] size-px opacity-0"
            />

            <CheckboxField
                v-model="querRecibo"
                label="Quero receber o recibo"
                description="Sem marcar, a contribuição fica anônima."
            />

            <template v-if="querRecibo">
                <CampoTexto
                    v-model="form.nome"
                    label="Nome"
                    :error="form.errors.nome"
                />
                <CampoTexto
                    v-model="form.email"
                    label="E-mail"
                    :error="form.errors.email"
                />

                <CheckboxField
                    v-model="souMembro"
                    label="Sou membro e quero ver no meu histórico"
                />

                <template v-if="souMembro">
                    <CampoTexto
                        v-model="form.cpf"
                        label="CPF"
                        placeholder="000.000.000-00"
                        mascara="###.###.###-##"
                        autocomplete="off"
                        :error="form.errors.cpf"
                    />
                    <CampoData
                        v-model="form.data_nascimento"
                        label="Data de nascimento"
                        :error="form.errors.data_nascimento"
                    />
                </template>

                <CheckboxField
                    v-model="form.consentimento"
                    label="Autorizo o uso destes dados para emitir meu recibo"
                    :error="form.errors.consentimento"
                />
            </template>

            <button
                type="submit"
                class="inline-flex w-full items-center justify-center rounded-[10px] bg-primary px-5 py-3 text-sm font-medium text-primary-foreground disabled:opacity-60"
                :disabled="form.processing"
            >
                Continuar
            </button>
        </form>
    </section>
</template>
