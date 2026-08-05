import { router } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';

/**
 * Filtros de listagem (busca + selects) com recarga parcial.
 *
 * Toda listagem do IBPaz repete o mesmo desenho: campo de busca, alguns selects,
 * paginacao preservando os filtros na URL. Em vez de reescrever o `router.get`
 * com debounce em cada pagina, ele mora aqui.
 *
 * A busca por texto espera o usuario parar de digitar; os selects disparam na
 * hora — trocar um filtro e uma decisao, digitar ainda e uma frase pela metade.
 */
export function useFiltrosListagem<T extends Record<string, string>>(
    url: string,
    iniciais: T,
    options?: { only?: string[]; debounceMs?: number },
) {
    const filtros = reactive({ ...iniciais }) as T;
    const carregando = ref(false);
    const debounceMs = options?.debounceMs ?? 350;

    let timer: ReturnType<typeof setTimeout> | undefined;

    function aplicar(imediato = false): void {
        if (timer !== undefined) {
            clearTimeout(timer);
        }

        const executar = () => {
            router.get(
                url,
                { ...filtros },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    only: options?.only,
                    onStart: () => {
                        carregando.value = true;
                    },
                    onFinish: () => {
                        carregando.value = false;
                    },
                },
            );
        };

        if (imediato) {
            executar();

            return;
        }

        timer = setTimeout(executar, debounceMs);
    }

    function limpar(): void {
        for (const chave of Object.keys(filtros)) {
            (filtros as Record<string, string>)[chave] = '';
        }

        aplicar(true);
    }

    // Cada chave e observada individualmente para diferenciar texto de select.
    for (const chave of Object.keys(iniciais)) {
        watch(
            () => (filtros as Record<string, string>)[chave],
            () => aplicar(chave !== 'busca'),
        );
    }

    return { filtros, carregando, aplicar, limpar };
}
