/**
 * O telefone e guardado no banco com so digitos (ver App\Support\Telefone). A mascara
 * existe para o olho humano e vive aqui, do lado da tela — nunca chega ao servidor.
 *
 * Formata em (##) ####-#### ou (##) #####-####, os mesmos dois formatos que o
 * `data-maska` do cadastro de clientes aceita na digitacao. O que nao couber em
 * nenhum dos dois (numero incompleto, DDI colado na frente) volta como veio: melhor
 * mostrar o dado cru do que uma formatacao inventada.
 */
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
