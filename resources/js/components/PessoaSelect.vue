<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { buscar } from '@/routes/pessoas';

/**
 * Busca de membro, visitante ou congregado no servidor.
 *
 * O `SearchableSelect` filtra uma lista que ja veio inteira. Aqui nao da: a igreja
 * tem centenas de pessoas, e cada tipo depende da permissao de quem busca.
 */
export type PessoaEncontrada = {
    tipo: 'membro' | 'visitante';
    id: number;
    nome: string;
    foto_url: string | null;
    categoria: string;
};

defineProps<{ label?: string; placeholder?: string; error?: string }>();

const emit = defineEmits<{ selecionar: [pessoa: PessoaEncontrada] }>();

const termo = ref('');
const resultados = ref<PessoaEncontrada[]>([]);
const aberto = ref(false);
const falhou = ref(false);
let espera: ReturnType<typeof setTimeout> | undefined;

async function pesquisar(valor: string): Promise<void> {
    try {
        const resposta = await fetch(buscar.url({ query: { termo: valor } }), {
            headers: { Accept: 'application/json' },
        });

        if (!resposta.ok) {
            throw new Error(String(resposta.status));
        }

        resultados.value = (await resposta.json()) as PessoaEncontrada[];
        falhou.value = false;
    } catch {
        resultados.value = [];
        falhou.value = true;
    }

    aberto.value = true;
}

watch(termo, (valor) => {
    clearTimeout(espera);

    if (valor.trim().length < 2) {
        aberto.value = false;

        return;
    }

    espera = setTimeout(() => void pesquisar(valor), 250);
});

onBeforeUnmount(() => clearTimeout(espera));

function escolher(pessoa: PessoaEncontrada): void {
    emit('selecionar', pessoa);
    termo.value = '';
    aberto.value = false;
}
</script>

<template>
    <div class="relative">
        <label v-if="label" class="field-label">{{ label }}</label>
        <input
            v-model="termo"
            type="search"
            class="field-input"
            :placeholder="placeholder ?? 'Digite o nome ou o celular...'"
        />
        <p v-if="error" class="field-error">{{ error }}</p>

        <ul
            v-if="aberto"
            class="adm-card absolute z-20 mt-1 max-h-64 w-full overflow-y-auto p-1"
        >
            <li
                v-for="pessoa in resultados"
                :key="`${pessoa.tipo}-${pessoa.id}`"
            >
                <button
                    type="button"
                    class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-secondary"
                    @click="escolher(pessoa)"
                >
                    <span>{{ pessoa.nome }}</span>
                    <span class="text-xs text-muted-foreground">
                        {{ pessoa.categoria }}
                    </span>
                </button>
            </li>
            <li
                v-if="resultados.length === 0"
                class="px-3 py-2 text-sm text-muted-foreground"
            >
                {{
                    falhou
                        ? 'Não foi possível buscar agora. Tente de novo.'
                        : 'Ninguém encontrado.'
                }}
            </li>
        </ul>
    </div>
</template>
