import type { ResultadoCompressao } from './comprimir-foto';

/** Tempo máximo de espera pelo worker antes de desistir da foto. */
const TEMPO_MAXIMO_DO_WORKER_MS = 60_000;

/**
 * Um worker por foto, encerrado ao responder. Custa alguns milissegundos e em
 * troca a memória da foto anterior é devolvida com certeza: com cem fotos de
 * 24 MP, isso importa mais que o tempo de abrir o worker.
 *
 * Falha do ambiente (worker que não sobe, quebra no meio ou nunca responde) vira
 * `motivo: "worker"` em vez de derrubar a fila com uma exceção.
 */
export function comprimirNoWorker(arquivo: File): Promise<ResultadoCompressao> {
    return new Promise((resolver) => {
        let worker: Worker;

        try {
            worker = new Worker(
                new URL('./comprimir-foto.worker.ts', import.meta.url),
                {
                    type: 'module',
                },
            );
        } catch {
            resolver({ ok: false, motivo: 'worker' });

            return;
        }

        let concluido = false;

        function encerrar(resultado: ResultadoCompressao): void {
            if (concluido) {
                return;
            }

            concluido = true;
            clearTimeout(temporizador);
            worker.terminate();
            resolver(resultado);
        }

        const temporizador = setTimeout(
            () => encerrar({ ok: false, motivo: 'worker' }),
            TEMPO_MAXIMO_DO_WORKER_MS,
        );

        worker.onmessage = (evento: MessageEvent<ResultadoCompressao>) =>
            encerrar(evento.data);
        worker.onerror = () => encerrar({ ok: false, motivo: 'worker' });
        worker.onmessageerror = () => encerrar({ ok: false, motivo: 'worker' });

        worker.postMessage(arquivo);
    });
}
