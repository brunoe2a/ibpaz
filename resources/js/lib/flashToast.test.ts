import { beforeEach, describe, expect, it, vi } from 'vitest';

const toastSuccess = vi.fn();
const toastError = vi.fn();
const toastInfo = vi.fn();
const toastWarning = vi.fn();

/** Handler registrado por `router.on('flash', ...)`. */
let ouvinte: ((evento: unknown) => void) | undefined;

vi.mock('@inertiajs/vue3', () => ({
    router: {
        on: (evento: string, handler: (evento: unknown) => void) => {
            if (evento === 'flash') {
                ouvinte = handler;
            }

            return () => {};
        },
    },
}));

vi.mock('@/composables/useSwal', () => ({
    useSwal: () => ({ toastSuccess, toastError, toastInfo, toastWarning }),
}));

const { initializeFlashToast } = await import('./flashToast');

/** Simula o `flash` que o Inertia publica em `page.flash`. */
function dispararFlash(flash: unknown): void {
    ouvinte?.({ detail: { flash } });
}

describe('flashToast', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        initializeFlashToast();
    });

    it('mostra sucesso, erro e informacao conforme o tipo', () => {
        dispararFlash({ toast: { type: 'success', message: 'Salvo.' } });
        dispararFlash({ toast: { type: 'error', message: 'Falhou.' } });
        dispararFlash({ toast: { type: 'info', message: 'Inativada.' } });

        expect(toastSuccess).toHaveBeenCalledWith('Salvo.');
        expect(toastError).toHaveBeenCalledWith('Falhou.');
        expect(toastInfo).toHaveBeenCalledWith('Inativada.');
    });

    it('mostra aviso como aviso, nao como informacao', () => {
        // O unico `warning` do sistema e a aprovacao em lote que deixou fichas
        // na fila — cair no toast azul de informacao esconde justamente o caso
        // em que a secretaria precisa voltar e resolver o que ficou.
        dispararFlash({
            toast: { type: 'warning', message: '48 de 50 aprovadas.' },
        });

        expect(toastWarning).toHaveBeenCalledWith('48 de 50 aprovadas.');
        expect(toastInfo).not.toHaveBeenCalled();
    });

    it('ignora flash sem toast', () => {
        dispararFlash({ conflitos: [{ id: 1 }] });
        dispararFlash(undefined);

        expect(toastSuccess).not.toHaveBeenCalled();
        expect(toastError).not.toHaveBeenCalled();
        expect(toastInfo).not.toHaveBeenCalled();
        expect(toastWarning).not.toHaveBeenCalled();
    });
});
