import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Leitura das permissoes do usuario logado, compartilhadas pelo Inertia em
 * `auth.can` (ver HandleInertiaRequests).
 *
 * Serve para esconder botoes e itens de menu. **Nao e autorizacao** — a rota
 * continua protegida pelo middleware `permission:` no servidor.
 */
export function usePermissoes() {
    const page = usePage();

    const can = computed<Record<string, boolean>>(
        () => (page.props.auth?.can as Record<string, boolean>) ?? {},
    );

    /** O usuario tem a permissao `modulo.acao`? */
    function pode(permissao: string): boolean {
        return can.value[permissao] === true;
    }

    /** Tem ao menos uma das permissoes informadas? */
    function podeAlguma(permissoes: string[]): boolean {
        return permissoes.some((permissao) => pode(permissao));
    }

    const papel = computed<string | null>(
        () => (page.props.auth?.papel as string | null) ?? null,
    );

    const veTodasCongregacoes = computed<boolean>(
        () => page.props.auth?.ve_todas_congregacoes === true,
    );

    const congregacaoId = computed<number | null>(
        () => (page.props.auth?.congregacao_id as number | null) ?? null,
    );

    return { pode, podeAlguma, papel, veTodasCongregacoes, congregacaoId };
}
