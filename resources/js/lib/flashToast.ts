import { router } from '@inertiajs/vue3';
import { useSwal } from '@/composables/useSwal';
import type { FlashToast } from '@/types/ui';

/**
 * Toast de flash vindo do servidor.
 *
 * O contrato e `Inertia::flash('toast', ['type' => ..., 'message' => ...])`
 * — o mecanismo de flash **proprio** do Inertia v3 (nao o `RedirectResponse::with()`
 * puro do Laravel). So o que passa por `Inertia::flash()` vira `page.flash`, que e
 * o que este listener (`router.on('flash', ...)`) le; `->with()` flasha pra sessao
 * numa chave que o Inertia nunca volta a ler, e o toast simplesmente nunca aparece.
 *
 * Achado da revisao final do branch `feature/pre-cadastro-membros`: 81 chamadas em
 * 11 controllers ainda usavam `->with('toast', ...)` — o padrao antigo, mudo.
 * **Todas migradas** (branch `fix/inertia-flash-toast`); o guarda que impede a
 * volta do padrao antigo e `tests/Feature/Ui/FlashDoInertiaTest.php`, que varre
 * `app/Http/Controllers` e reprova qualquer `->with()` com chave de flash de UI.
 */
export function initializeFlashToast(): void {
    const { toastSuccess, toastError, toastInfo, toastWarning } = useSwal();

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
        } else if (data.type === 'warning') {
            // `warning` e o unico tipo do `FlashToast` que caia no `else` e
            // saisse como toast azul de informacao — justamente o caso em que
            // parte do lote nao foi aprovada e a secretaria precisa reparar.
            toastWarning(data.message);
        } else {
            toastInfo(data.message);
        }
    });
}
