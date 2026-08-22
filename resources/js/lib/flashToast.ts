import { router } from '@inertiajs/vue3';
import { useSwal } from '@/composables/useSwal';
import type { FlashToast } from '@/types/ui';

/**
 * Toast de flash vindo do servidor.
 *
 * O contrato certo e `Inertia::flash('toast', ['type' => ..., 'message' => ...])`
 * — o mecanismo de flash **proprio** do Inertia v3 (nao o `RedirectResponse::with()`
 * puro do Laravel). So o que passa por `Inertia::flash()` vira `page.flash`, que e
 * o que este listener (`router.on('flash', ...)`) le; `->with()` flasha pra sessao
 * numa chave que o Inertia nunca volta a ler, e o toast simplesmente nunca aparece.
 *
 * Achado da revisao final do branch `feature/pre-cadastro-membros`: 80 chamadas em
 * 11 controllers ainda usam `->with('toast', ...)` (o padrao antigo, quebrado) —
 * so `ProfileController`, `SecurityController` e `PreCadastroController` usam
 * `Inertia::flash()` hoje. Migrar os outros 11 e trabalho pendente, fora do escopo
 * daquela correcao; qualquer controller novo deve nascer com `Inertia::flash()`.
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
