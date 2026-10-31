<script setup lang="ts">
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';

const emit = defineEmits<{
    success: [];
}>();

const getDefaultPasskeyName = () => {
    const ua = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, os].filter(Boolean).join(' no ') || '';
};

const name = ref(getDefaultPasskeyName());
const showForm = ref(false);

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    onSuccess: () => {
        name.value = '';
        showForm.value = false;
        emit('success');
    },
});

const handleSubmit = async (event: Event) => {
    event.preventDefault();

    if (!name.value.trim()) {
        return;
    }

    await register(name.value);
};

const handleCancel = () => {
    showForm.value = false;
    name.value = '';
};
</script>

<template>
    <p v-if="!isSupported" class="text-sm text-muted-foreground">
        Este navegador não oferece suporte a passkeys.
    </p>

    <Button
        v-else-if="!showForm"
        variant="outline"
        class="h-10 rounded-[10px] font-semibold"
        @click="showForm = true"
    >
        <Plus />
        Cadastrar passkey
    </Button>

    <form
        v-else
        class="space-y-4 rounded-xl border border-border bg-secondary/40 p-4"
        @submit="handleSubmit"
    >
        <div>
            <label class="field-label" for="passkey-name">
                Nome da passkey
            </label>
            <input
                id="passkey-name"
                type="text"
                v-model="name"
                placeholder="Ex.: MacBook Pro, iPhone da secretaria"
                class="field-input mt-1"
                autofocus
            />
            <p class="mt-1.5 text-xs text-muted-foreground">
                Um nome ajuda você a reconhecer esta passkey depois.
            </p>
        </div>

        <InputError v-if="error" :message="error" />

        <div class="flex gap-2">
            <Button
                type="submit"
                class="h-10 rounded-[10px] px-5 font-semibold"
                :disabled="isLoading || !name.trim()"
            >
                {{ isLoading ? 'Cadastrando...' : 'Cadastrar passkey' }}
            </Button>
            <Button
                type="button"
                variant="ghost"
                class="h-10 rounded-[10px] font-semibold"
                @click="handleCancel"
            >
                Cancelar
            </Button>
        </div>
    </form>
</template>
