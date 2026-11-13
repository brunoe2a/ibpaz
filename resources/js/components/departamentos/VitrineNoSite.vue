<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Globe, Trash2 } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import ArquivoField from '@/components/ArquivoField.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import InputError from '@/components/InputError.vue';
import StatusTag from '@/components/StatusTag.vue';
import { useSwal } from '@/composables/useSwal';
import * as departamentosRoutes from '@/routes/departamentos';

export type VitrineDoDepartamento = {
    id: number;
    exibir_no_site: boolean;
    site_rotulo: string | null;
    site_publico: string | null;
    site_lema: string | null;
    site_horario: string | null;
    site_descricao: string | null;
    site_ordem: number;
    site_imagem_url: string | null;
    lideres: {
        id: number;
        nome: string;
        cargo: string | null;
    }[];
};

const props = defineProps<{
    departamento: VitrineDoDepartamento;
    /** Quem só visualiza vê o resumo, sem formulário. */
    editavel: boolean;
}>();

const { toastError } = useSwal();

const form = useForm({
    exibir_no_site: false,
    site_rotulo: '',
    site_publico: '',
    site_lema: '',
    site_horario: '',
    site_descricao: '',
    site_ordem: '0',
    site_imagem: null as File | null,
    remover_imagem: false,
    lideres: [] as { id: number; cargo: string }[],
});

const imagemRemovida = ref(false);

function lideresDoServidor(): { id: number; cargo: string }[] {
    return props.departamento.lideres.map((l) => ({
        id: l.id,
        cargo: l.cargo ?? '',
    }));
}

function carregar(): void {
    const d = props.departamento;

    form.clearErrors();
    form.exibir_no_site = d.exibir_no_site;
    form.site_rotulo = d.site_rotulo ?? '';
    form.site_publico = d.site_publico ?? '';
    form.site_lema = d.site_lema ?? '';
    form.site_horario = d.site_horario ?? '';
    form.site_descricao = d.site_descricao ?? '';
    form.site_ordem = String(d.site_ordem);
    form.site_imagem = null;
    form.remover_imagem = false;
    form.lideres = lideresDoServidor();
    imagemRemovida.value = false;
}

carregar();

// Só a liderança é acompanhada: outras visitas da página (adicionar
// participante, registrar saída) reenviam o departamento e não podem apagar o
// que está digitado. A assinatura muda apenas quando a lista muda de verdade.
watch(
    () =>
        props.departamento.lideres
            .map((l) => `${l.id}|${l.nome}|${l.cargo ?? ''}`)
            .join(';'),
    () => {
        form.lideres = lideresDoServidor();
    },
);

function removerImagem(): void {
    form.site_imagem = null;
    form.remover_imagem = true;
    imagemRemovida.value = true;
}

function escolherImagem(evento: Event): void {
    form.site_imagem = (evento.target as HTMLInputElement).files?.[0] ?? null;
    form.remover_imagem = false;
    imagemRemovida.value = false;
}

function salvar(): void {
    form.transform((dados) => ({ ...dados, _method: 'put' })).post(
        departamentosRoutes.site.url(props.departamento.id),
        {
            forceFormData: true,
            preserveScroll: true,
            // Os valores salvos passam a ser a base do formulário.
            onSuccess: carregar,
            onError: () => toastError('Confira os campos destacados.'),
        },
    );
}
</script>

<template>
    <section class="adm-card overflow-hidden">
        <header
            class="flex items-center gap-2 border-b border-[color:var(--border-soft)] px-4 py-3"
        >
            <Globe class="size-4 text-primary" />
            <h2 class="adm-title text-sm">Vitrine no site</h2>
            <StatusTag
                class="ml-auto"
                :tone="departamento.exibir_no_site ? 'success' : 'neutral'"
            >
                {{ departamento.exibir_no_site ? 'No ar' : 'Oculto' }}
            </StatusTag>
        </header>

        <dl
            v-if="!editavel"
            class="grid gap-3 p-4 text-[13px] sm:grid-cols-2 xl:grid-cols-3"
        >
            <div>
                <dt class="field-label">Rótulo</dt>
                <dd>{{ departamento.site_rotulo ?? '—' }}</dd>
            </div>
            <div>
                <dt class="field-label">Público</dt>
                <dd>{{ departamento.site_publico ?? '—' }}</dd>
            </div>
            <div>
                <dt class="field-label">Horário</dt>
                <dd>{{ departamento.site_horario ?? '—' }}</dd>
            </div>
            <div class="sm:col-span-2 xl:col-span-3">
                <dt class="field-label">Lema</dt>
                <dd>{{ departamento.site_lema ?? '—' }}</dd>
            </div>
            <div class="sm:col-span-2 xl:col-span-3">
                <dt class="field-label">Descrição no site</dt>
                <dd class="whitespace-pre-line">
                    {{ departamento.site_descricao ?? '—' }}
                </dd>
            </div>
            <div class="sm:col-span-2 xl:col-span-3">
                <dt class="field-label">Imagem</dt>
                <dd>
                    <img
                        v-if="departamento.site_imagem_url"
                        :src="departamento.site_imagem_url"
                        alt="Imagem da vitrine"
                        class="mt-1 h-24 w-40 rounded-[10px] border border-border object-cover"
                    />
                    <span v-else>—</span>
                </dd>
            </div>
        </dl>

        <form v-else class="flex flex-col gap-4 p-4" @submit.prevent="salvar">
            <CheckboxField
                v-model="form.exibir_no_site"
                label="Mostrar no site"
                description="O departamento só aparece no site se também estiver ativo."
                :error="form.errors.exibir_no_site"
            />

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <CampoTexto
                    v-model="form.site_rotulo"
                    label="Rótulo"
                    placeholder="Ensino"
                    maxlength="40"
                    :error="form.errors.site_rotulo"
                />
                <CampoTexto
                    v-model="form.site_publico"
                    label="Público"
                    placeholder="Todas as idades"
                    maxlength="40"
                    :error="form.errors.site_publico"
                />
                <CampoTexto
                    v-model="form.site_horario"
                    label="Horário"
                    placeholder="Domingo, 9h"
                    maxlength="120"
                    :error="form.errors.site_horario"
                />
                <CampoTexto
                    v-model="form.site_ordem"
                    label="Ordem"
                    type="number"
                    dica="Menor número aparece primeiro."
                    :error="form.errors.site_ordem"
                />
            </div>

            <CampoTexto
                v-model="form.site_lema"
                label="Lema"
                maxlength="120"
                :error="form.errors.site_lema"
            />

            <CampoArea
                v-model="form.site_descricao"
                label="Descrição no site"
                dica="Texto público, escrito para quem visita o site (até 600 caracteres). A descrição interna do departamento não é publicada."
                :error="form.errors.site_descricao"
            />

            <div>
                <label class="field-label">Imagem (opcional)</label>
                <div
                    v-if="departamento.site_imagem_url && !imagemRemovida"
                    class="mt-1 mb-2 flex items-end gap-3"
                >
                    <img
                        :src="departamento.site_imagem_url"
                        alt="Imagem atual"
                        class="h-24 w-40 rounded-[10px] border border-border object-cover"
                    />
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 text-[12.5px] font-medium text-destructive"
                        @click="removerImagem"
                    >
                        <Trash2 class="size-3.5" />
                        Remover imagem
                    </button>
                </div>
                <ArquivoField
                    accept="image/*"
                    class="mt-1"
                    texto="Escolher imagem"
                    dica="JPG, PNG ou WebP de até 8 MB"
                    :selecionados="form.site_imagem"
                    @change="escolherImagem"
                />
                <InputError :message="form.errors.site_imagem" />
            </div>

            <div v-if="form.lideres.length > 0">
                <label class="field-label">Cargo de cada líder no site</label>
                <div class="mt-1 grid gap-3 sm:grid-cols-2">
                    <div
                        v-for="(lider, indice) in form.lideres"
                        :key="lider.id"
                    >
                        <CampoTexto
                            v-model="lider.cargo"
                            :label="departamento.lideres[indice]?.nome ?? ''"
                            placeholder="Líder, Diretor, Ministro..."
                            maxlength="60"
                            :error="form.errors[`lideres.${indice}.cargo`]"
                        />
                        <InputError
                            :message="form.errors[`lideres.${indice}.id`]"
                        />
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-[10px] bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar vitrine' }}
                </button>
            </div>
        </form>
    </section>
</template>
