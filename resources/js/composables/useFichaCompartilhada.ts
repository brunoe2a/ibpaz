import { inject, provide } from 'vue';
import type { ErrosDaFicha } from '@/types/ficha';

/**
 * Contexto do formulário de ficha.
 *
 * As fichas do IBPaz (membro, candidato ao batismo) são montadas por blocos —
 * `FichaDadosPessoais`, `FichaDadosProfissionais`, `FichaFamilia` — que
 * precisam escrever no mesmo objeto de formulário. Passar o objeto como prop e
 * escrever nele funciona, mas é mutação de prop: o Vue não reclama, o ESLint
 * sim, e com razão — quem lê o bloco não tem como saber que ele altera algo de
 * fora.
 *
 * Com `provide`/`inject` a intenção fica explícita: a página **fornece** a ficha
 * e os blocos **usam** a ficha. É o mesmo objeto (do `useForm` do Inertia), com
 * `errors` junto, e sem um `v-model` por campo no pai.
 */
const CHAVE_FICHA = Symbol('ficha-ibpaz');

export type FichaCompartilhada<T> = T & { errors: ErrosDaFicha };

export function fornecerFicha<T extends object>(
    ficha: FichaCompartilhada<T>,
): void {
    provide(CHAVE_FICHA, ficha);
}

export function usarFicha<T extends object>(): FichaCompartilhada<T> {
    const ficha = inject<FichaCompartilhada<T>>(CHAVE_FICHA);

    if (!ficha) {
        throw new Error(
            'Bloco de ficha usado fora de um formulário: a página precisa chamar fornecerFicha(form).',
        );
    }

    return ficha;
}
