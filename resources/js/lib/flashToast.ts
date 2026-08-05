import { router } from '@inertiajs/vue3';
import { useSwal } from '@/composables/useSwal';
import type { FlashToast } from '@/types/ui';

/**
 * Toast de flash vindo do servidor.
 *
 * O backend responde com `->with('toast', ['type' => ..., 'message' => ...])` e a
 * tela mostra o retorno sem que cada pagina precise tratar sucesso na mao. Passa
 * pelo `useSwal` para que servidor e cliente falem com a mesma voz visual.
 */
export function initializeFlashToast(): void {
    const { toastSuccess, toastError, toastInfo } = useSwal();

    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        if (data.type === 'error') {
            toastError(data.message);
        } else if (data.type === 'success') {
            toastSuccess(data.message);
        } else {
            toastInfo(data.message);
        }
    });
}
