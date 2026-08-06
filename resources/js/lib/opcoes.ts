/**
 * Ajudantes para montar as opções dos selects.
 *
 * Os enums do backend já chegam no formato `{ value, label }` — para eles não
 * é preciso nada disto. O que se repetia nas telas era converter listas de
 * entidades (`{ id, nome }`) e escrever à mão os pares "Ativos/Inativos" em
 * cada filtro.
 */

export type Opcao = { value: string; label: string };

/**
 * Converte uma lista de entidades em opções de select.
 *
 * O `value` sai como string porque é isso que o select devolve e é isso que
 * vai na querystring do filtro — converter no fim, e não no meio, evita o
 * `1 !== '1'` que some com a opção selecionada.
 */
export function paraOpcoes<T>(
    itens: readonly T[],
    valor: (item: T) => string | number,
    rotulo: (item: T) => string,
): Opcao[] {
    return itens.map((item) => ({
        value: String(valor(item)),
        label: rotulo(item),
    }));
}

/** Lista de entidades no formato `{ id, nome }` — o caso mais comum. */
export function opcoesPorNome<T extends { id: number; nome: string }>(
    itens: readonly T[],
): Opcao[] {
    return paraOpcoes(
        itens,
        (i) => i.id,
        (i) => i.nome,
    );
}

/** Filtro de situação para substantivo masculino (usuário, departamento). */
export const OPCOES_DE_SITUACAO: Opcao[] = [
    { value: 'ativo', label: 'Ativos' },
    { value: 'inativo', label: 'Inativos' },
];

/** Filtro de situação para substantivo feminino (congregação). */
export const OPCOES_DE_SITUACAO_FEMININA: Opcao[] = [
    { value: 'ativa', label: 'Ativas' },
    { value: 'inativa', label: 'Inativas' },
];
