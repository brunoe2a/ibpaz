/**
 * Compressão de foto **no navegador**, antes do envio em lote. Mesmo desenho do
 * site do CRECI-MT (`Sites/site-crecimt-novo/src/lib/arquivos/comprimir-foto.ts`).
 *
 * Uma foto de câmera tem 20 MB: cem originais seriam 2 GB de upload e a VPS teria
 * de abrir cada uma de 24 MP. Reduzir aqui poupa os dois.
 *
 * Não é camada de segurança. O servidor recodifica tudo de novo
 * (`RecodificadorDeImagem`); um envio que pule esta função recebe o mesmo
 * tratamento de um que passe por ela.
 *
 * Roda dentro de um Web Worker (`comprimir-foto.worker.ts`): abrir uma foto de
 * 24 MP leva centenas de milissegundos, e na tela principal isso travaria a
 * barra de progresso.
 */

/** Lado maior da foto enviada. Sobra para a galeria em tela cheia. */
export const LADO_MAXIMO = 2000;

export const TETO_BYTES = 900 * 1024;

/** Degraus de qualidade do JPEG, do melhor para o menor arquivo. */
const QUALIDADES = [0.9, 0.8, 0.7] as const;

export type ResultadoCompressao =
    | { ok: true; blob: Blob; largura: number; altura: number }
    | { ok: false; motivo: 'ilegivel' | 'grande-demais' | 'worker' };

/**
 * Reduz pelo **lado maior**, não pela largura: uma foto em pé de 2000×3000 em
 * JPEG passaria do teto. Foto menor fica como está, porque ampliar só borra e
 * engorda o arquivo.
 */
export function dimensoesReduzidas(
    largura: number,
    altura: number,
    ladoMaximo = LADO_MAXIMO,
): { largura: number; altura: number } {
    const maior = Math.max(largura, altura);

    if (maior <= ladoMaximo) {
        return { largura, altura };
    }

    const escala = ladoMaximo / maior;

    return {
        largura: Math.max(1, Math.round(largura * escala)),
        altura: Math.max(1, Math.round(altura * escala)),
    };
}

/**
 * Abre, reduz e gera JPEG. Nunca lança: a fila precisa de um resultado para
 * marcar a foto, e uma exceção aqui derrubaria o lote inteiro.
 *
 * O EXIF não é copiado para o arquivo novo: a coordenada de GPS e os dados da
 * câmera não saem do computador de quem envia.
 */
export async function comprimirFoto(
    arquivo: Blob,
): Promise<ResultadoCompressao> {
    let imagem: ImageBitmap;

    try {
        // A orientação do EXIF é aplicada pelo navegador: foto em pé chega em pé.
        imagem = await createImageBitmap(arquivo);
    } catch {
        return { ok: false, motivo: 'ilegivel' };
    }

    try {
        const { largura, altura } = dimensoesReduzidas(
            imagem.width,
            imagem.height,
        );
        const tela = new OffscreenCanvas(largura, altura);
        const contexto = tela.getContext('2d');

        if (!contexto) {
            return { ok: false, motivo: 'ilegivel' };
        }

        // Fundo branco: PNG com transparência viraria preto no JPEG.
        contexto.fillStyle = 'white';
        contexto.fillRect(0, 0, largura, altura);
        contexto.drawImage(imagem, 0, 0, largura, altura);

        for (const qualidade of QUALIDADES) {
            const blob = await tela.convertToBlob({
                type: 'image/jpeg',
                quality: qualidade,
            });

            if (blob.size <= TETO_BYTES) {
                return { ok: true, blob, largura, altura };
            }
        }

        return { ok: false, motivo: 'grande-demais' };
    } catch {
        return { ok: false, motivo: 'ilegivel' };
    } finally {
        // Uma foto de 24 MP aberta ocupa ~100 MB. Sem `close()`, cem delas
        // esgotam a memória da aba antes do coletor de lixo agir.
        imagem.close();
    }
}
