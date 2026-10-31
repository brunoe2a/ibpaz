import type { ResultadoCompressao } from './comprimir-foto';

/**
 * Fila do envio em lote: comprime, envia e analisa uma foto por vez.
 *
 * Fica fora do componente para ser testada sem tela: é aqui que moram a ordem e
 * as novas tentativas, e o componente só desenha o que `atualizar` relata.
 */

export type SituacaoDaFoto =
    | 'aguardando'
    | 'comprimindo'
    | 'enviando'
    | 'analisando'
    | 'enviada'
    | 'falhou';

export type ItemDaFila = {
    chave: string;
    arquivo: File;
    situacao: SituacaoDaFoto;
    erro?: string;
};

export type RespostaDoEnvio = {
    ok: boolean;
    status: number;
    id?: number;
    erro?: string;
};

export type DependenciasDaFila = {
    comprimir: (arquivo: File) => Promise<ResultadoCompressao>;
    enviar: (arquivo: Blob, nome: string) => Promise<RespostaDoEnvio>;
    /** Ausente quando não há membro preparado para comparar. */
    analisar?: (foto: number, imagem: Blob) => Promise<number>;
    esperar: (ms: number) => Promise<void>;
    atualizar: (chave: string, mudanca: Partial<ItemDaFila>) => void;
};

export type ResumoDaFila = {
    enviadas: number;
    falhas: number;
    sugestoes: number;
};

/** Espera antes da 2ª e da 3ª tentativa de uma foto. */
export const ESPERAS_ENTRE_TENTATIVAS = [2000, 5000];

const MENSAGENS_DE_COMPRESSAO = {
    ilegivel: 'Não foi possível abrir esta foto.',
    'grande-demais': 'A foto não ficou pequena o bastante para envio.',
    worker: 'Não foi possível preparar a foto. Recarregue a página e tente de novo.',
} as const;

/** 429 e 5xx passam sozinhos. 4xx é a foto mesmo: tentar de novo dá o mesmo erro. */
function ehPassageiro(status: number): boolean {
    return status === 0 || status === 429 || status >= 500;
}

async function enviarComTentativas(
    blob: Blob,
    nome: string,
    d: DependenciasDaFila,
): Promise<RespostaDoEnvio> {
    let resposta = await d.enviar(blob, nome);

    for (const espera of ESPERAS_ENTRE_TENTATIVAS) {
        if (resposta.ok || !ehPassageiro(resposta.status)) {
            break;
        }

        await d.esperar(espera);
        resposta = await d.enviar(blob, nome);
    }

    return resposta;
}

export async function executarFila(
    itens: readonly ItemDaFila[],
    d: DependenciasDaFila,
): Promise<ResumoDaFila> {
    const resumo: ResumoDaFila = { enviadas: 0, falhas: 0, sugestoes: 0 };

    // A primeira falha do modelo desliga a análise do lote: a foto já está
    // salva, e repetir a falha em cada uma só atrasaria o envio.
    let analisar = d.analisar;

    for (const item of itens) {
        if (item.situacao !== 'aguardando') {
            continue;
        }

        d.atualizar(item.chave, { situacao: 'comprimindo', erro: undefined });

        const compressao = await d.comprimir(item.arquivo);

        if (!compressao.ok) {
            d.atualizar(item.chave, {
                situacao: 'falhou',
                erro: MENSAGENS_DE_COMPRESSAO[compressao.motivo],
            });
            resumo.falhas++;
            continue;
        }

        d.atualizar(item.chave, { situacao: 'enviando' });

        const envio = await enviarComTentativas(
            compressao.blob,
            item.arquivo.name,
            d,
        );

        if (!envio.ok || envio.id === undefined) {
            d.atualizar(item.chave, {
                situacao: 'falhou',
                erro: envio.erro ?? 'Não foi possível enviar esta foto.',
            });
            resumo.falhas++;
            continue;
        }

        resumo.enviadas++;

        if (analisar) {
            d.atualizar(item.chave, { situacao: 'analisando' });

            try {
                resumo.sugestoes += await analisar(envio.id, compressao.blob);
            } catch {
                analisar = undefined;
            }
        }

        d.atualizar(item.chave, { situacao: 'enviada' });
    }

    return resumo;
}
