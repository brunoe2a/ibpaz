<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import PageHero from '@/components/PageHero.vue';
import RichTextField from '@/components/RichTextField.vue';
import { useSwal } from '@/composables/useSwal';
import { salvar as rotaSalvar } from '@/routes/comunicacao/configuracoes';

type Regra = {
    rotulo: string;
    ligado: boolean;
    antecedencia: number;
    canais: string[];
};

const props = defineProps<{
    parabens: { ligado: boolean; assunto: string; corpo: string };
    lembretes: Record<string, Regra>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configurações', href: '/comunicacao/configuracoes' },
        ],
    },
});

const { toastError } = useSwal();

const barra = [['bold', 'italic', 'underline'], ['link'], ['clean']];

const form = useForm({
    parabens: { ...props.parabens } as {
        ligado: boolean;
        assunto: string;
        corpo: string | null;
    },
    lembretes: JSON.parse(
        JSON.stringify(props.lembretes),
    ) as typeof props.lembretes,
});

function alternarCanal(regra: Regra, canal: string, marcado: boolean): void {
    regra.canais = marcado
        ? [...regra.canais, canal]
        : regra.canais.filter((item) => item !== canal);
}

function salvar(): void {
    form.put(rotaSalvar.url(), {
        preserveScroll: true,
        onError: () => toastError('Confira os campos destacados.'),
    });
}
</script>

<template>
    <Head title="Configurações da comunicação" />

    <form class="flex flex-col gap-6 p-4 sm:p-6" @submit.prevent="salvar">
        <PageHero
            title="Configurações da "
            title-accent="comunicação"
            description="Parabéns e lembretes automáticos."
        />

        <section class="adm-card flex flex-col gap-4 p-5">
            <p class="adm-eyebrow">Parabéns por e-mail</p>
            <CheckboxField
                v-model="form.parabens.ligado"
                label="Enviar parabéns às 8h de Cuiabá"
                description="Só para membros ativos com e-mail que não pediram para sair da lista."
            />
            <CampoTexto
                v-model="form.parabens.assunto"
                label="Assunto"
                :error="form.errors['parabens.assunto']"
            />
            <RichTextField
                v-model="form.parabens.corpo"
                label="Mensagem"
                :toolbar="barra"
                :error="form.errors['parabens.corpo']"
            />
        </section>

        <section class="adm-card flex flex-col gap-5 p-5">
            <p class="adm-eyebrow">Lembretes automáticos</p>

            <div
                v-for="(regra, tipo) in form.lembretes"
                :key="tipo"
                class="flex flex-col gap-2 border-t border-border pt-4 first:border-0 first:pt-0"
            >
                <CheckboxField v-model="regra.ligado" :label="regra.rotulo" />

                <div
                    v-if="regra.ligado"
                    class="flex flex-wrap items-center gap-x-5 gap-y-2 pl-7"
                >
                    <label
                        v-if="tipo !== 'visitante'"
                        class="flex items-center gap-2 text-sm"
                    >
                        Avisar
                        <input
                            v-model.number="regra.antecedencia"
                            type="number"
                            min="0"
                            max="30"
                            class="field-input w-20"
                        />
                        dias antes
                    </label>
                    <CheckboxField
                        :model-value="regra.canais.includes('portal')"
                        label="No sino"
                        @update:model-value="
                            alternarCanal(regra, 'portal', $event)
                        "
                    />
                    <CheckboxField
                        :model-value="regra.canais.includes('email')"
                        label="Por e-mail"
                        @update:model-value="
                            alternarCanal(regra, 'email', $event)
                        "
                    />
                    <CheckboxField
                        :model-value="regra.canais.includes('whatsapp')"
                        label="Por WhatsApp"
                        @update:model-value="
                            alternarCanal(regra, 'whatsapp', $event)
                        "
                    />
                </div>
            </div>
        </section>

        <button
            type="submit"
            class="self-start rounded-[10px] bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
            :disabled="form.processing"
        >
            Salvar
        </button>
    </form>
</template>
