import { router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import type { SweetAlertOptions } from 'sweetalert2';

// Tema do projeto (Adminator azure). Usa CSS vars → adapta a light/dark automaticamente.
const base: SweetAlertOptions = {
    background: 'var(--card)',
    color: 'var(--foreground)',
    cancelButtonColor: 'var(--muted-foreground)',
    reverseButtons: true,
    buttonsStyling: true,
    customClass: {
        popup: 'rounded-2xl',
        confirmButton: 'rounded-lg font-semibold',
        cancelButton: 'rounded-lg font-semibold',
    },
};

const toastBase: SweetAlertOptions = {
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timerProgressBar: true,
    background: 'var(--card)',
    color: 'var(--foreground)',
    customClass: { popup: 'rounded-xl' },
};

export function useSwal() {
    /** Confirmação de exclusão (botão primário em vermelho) + executa a requisição. */
    async function confirmDelete(
        message: string,
        deleteUrl: string,
        options?: {
            method?: 'delete' | 'post';
            preserveState?: boolean;
            onSuccess?: () => void;
            onError?: () => void;
        },
    ): Promise<void> {
        const result = await Swal.fire({
            ...base,
            title: 'Tem certeza?',
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: 'var(--destructive)',
            confirmButtonText: 'Sim, remover',
            cancelButtonText: 'Cancelar',
        });

        if (result.isConfirmed) {
            router.visit(deleteUrl, {
                method: options?.method || 'delete',
                preserveScroll: true,
                preserveState: options?.preserveState ?? false,
                onSuccess: () => options?.onSuccess?.(),
                onError: () => {
                    if (options?.onError) {
                        options.onError();
                    } else {
                        toastError(
                            'Não foi possível remover. Tente novamente.',
                        );
                    }
                },
            });
        }
    }

    /** Confirmação genérica (botão primário azul). Retorna true se confirmado. */
    async function confirmAction(
        title: string,
        text = '',
        confirmText = 'Confirmar',
    ): Promise<boolean> {
        const result = await Swal.fire({
            ...base,
            title,
            text,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: 'var(--primary)',
            confirmButtonText: confirmText,
            cancelButtonText: 'Cancelar',
        });

        return result.isConfirmed;
    }

    function toastSuccess(message: string): void {
        Swal.fire({
            ...toastBase,
            icon: 'success',
            title: message,
            timer: 2600,
        });
    }

    function toastError(message: string): void {
        Swal.fire({ ...toastBase, icon: 'error', title: message, timer: 4000 });
    }

    function toastInfo(message: string): void {
        Swal.fire({ ...toastBase, icon: 'info', title: message, timer: 3000 });
    }

    /**
     * Aviso: a ação foi feita, mas alguma coisa ficou pelo caminho — o caso da
     * aprovação em lote que deixa fichas na fila. Fica na tela o mesmo tempo do
     * erro, porque exige uma decisão de quem está operando.
     */
    function toastWarning(message: string): void {
        Swal.fire({
            ...toastBase,
            icon: 'warning',
            title: message,
            timer: 4000,
        });
    }

    /** Alerta de erro (modal). */
    function alertError(title: string, text = ''): void {
        Swal.fire({
            ...base,
            title,
            text,
            icon: 'error',
            confirmButtonColor: 'var(--primary)',
            confirmButtonText: 'Fechar',
        });
    }

    /**
     * Aviso informativo (modal). Para conteudo que o usuario precisa ler e
     * anotar antes de fechar — senha temporaria, protocolo, codigo.
     */
    function alertInfo(title: string, text = ''): void {
        Swal.fire({
            ...base,
            title,
            text,
            icon: 'info',
            confirmButtonColor: 'var(--primary)',
            confirmButtonText: 'Entendi',
        });
    }

    return {
        confirmDelete,
        confirmAction,
        toastSuccess,
        toastError,
        toastInfo,
        toastWarning,
        alertError,
        alertInfo,
    };
}
