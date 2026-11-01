/**
 * Máscaras de exibição.
 *
 * O banco guarda **só dígitos** (CEP, telefone) — a máscara existe para o olho
 * humano e vive aqui, do lado da tela, nunca chegando ao servidor. Para máscara
 * durante a digitação usamos a diretiva `vMaska` do pacote `maska`.
 *
 * O que não couber no formato esperado volta como veio: melhor mostrar o dado
 * cru do que uma formatação inventada.
 */

/** `(65) 3333-4444` ou `(65) 99999-8888`. */
export function formatarTelefone(valor?: string | null): string {
    if (!valor) {
        return '';
    }

    const digitos = String(valor).replace(/\D/g, '');

    if (digitos.length === 10) {
        return `(${digitos.slice(0, 2)}) ${digitos.slice(2, 6)}-${digitos.slice(6)}`;
    }

    if (digitos.length === 11) {
        return `(${digitos.slice(0, 2)}) ${digitos.slice(2, 7)}-${digitos.slice(7)}`;
    }

    return String(valor);
}

/** `78000-000`. */
export function formatarCep(valor?: string | null): string {
    if (!valor) {
        return '';
    }

    const digitos = String(valor).replace(/\D/g, '');

    if (digitos.length !== 8) {
        return String(valor);
    }

    return `${digitos.slice(0, 5)}-${digitos.slice(5)}`;
}

/** Tira tudo que não é dígito — usado antes de enviar ao servidor. */
export function somenteDigitos(valor?: string | null): string {
    return valor ? String(valor).replace(/\D/g, '') : '';
}

/**
 * CPF mascarado, formatando parcialmente enquanto a pessoa digita.
 *
 * O corte em 11 dígitos é o que impede o campo de aceitar um "CPF" de 15
 * números — validar isso só no backend deixaria a pessoa descobrir o erro
 * depois de preencher a ficha inteira.
 */
export function formatarCpf(valor?: string | null): string {
    const digitos = somenteDigitos(valor).slice(0, 11);

    if (digitos.length <= 3) {
        return digitos;
    }

    if (digitos.length <= 6) {
        return `${digitos.slice(0, 3)}.${digitos.slice(3)}`;
    }

    if (digitos.length <= 9) {
        return `${digitos.slice(0, 3)}.${digitos.slice(3, 6)}.${digitos.slice(6)}`;
    }

    return `${digitos.slice(0, 3)}.${digitos.slice(3, 6)}.${digitos.slice(6, 9)}-${digitos.slice(9)}`;
}

/** `12/03/2026` a partir de `2026-03-12`. */
export function formatarData(valor?: string | null): string {
    if (!valor) {
        return '';
    }

    const partes = valor.slice(0, 10).split('-');

    if (partes.length !== 3) {
        return valor;
    }

    return `${partes[2]}/${partes[1]}/${partes[0]}`;
}

/** Endereço em uma linha só, pulando os pedaços vazios. */
export function enderecoResumido(partes: {
    endereco?: string | null;
    bairro?: string | null;
    cidade?: string | null;
    estado?: string | null;
}): string {
    const local = [partes.cidade, partes.estado].filter(Boolean).join('/');

    return [partes.endereco, partes.bairro, local].filter(Boolean).join(' · ');
}

/** Siglas das unidades federativas, para o select de estado. */
export const UNIDADES_FEDERATIVAS = [
    'AC',
    'AL',
    'AP',
    'AM',
    'BA',
    'CE',
    'DF',
    'ES',
    'GO',
    'MA',
    'MT',
    'MS',
    'MG',
    'PA',
    'PB',
    'PR',
    'PE',
    'PI',
    'RJ',
    'RN',
    'RS',
    'RO',
    'RR',
    'SC',
    'SP',
    'SE',
    'TO',
] as const;

/** R$ 1.234,56. Aceita o texto decimal que vem do backend. */
export function formatarMoeda(valor?: number | string | null): string {
    return Number(valor ?? 0).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });
}
