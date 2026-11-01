import { onBeforeUnmount, ref, shallowRef } from 'vue';

type LeitorDeQr = {
    start: () => Promise<void>;
    stop: () => void;
    destroy: () => void;
};

function motivoDaFalha(erro: unknown): string {
    const nome = (erro as { name?: string }).name;

    if (nome === 'NotAllowedError') {
        return 'O navegador não liberou a câmera. Permita o acesso nas configurações do site.';
    }

    if (nome === 'NotReadableError' || nome === 'AbortError') {
        return 'A câmera está em uso por outro aplicativo.';
    }

    return window.isSecureContext
        ? 'Não foi possível abrir a câmera. Use a busca ou o leitor USB.'
        : 'A câmera só funciona em endereço com HTTPS.';
}

/** Câmera sob demanda: quem usa leitor USB ou busca não paga o decodificador. */
export function useLeitorDeQr(aoLer: (codigo: string) => void) {
    const video = ref<HTMLVideoElement | null>(null);
    const leitor = shallowRef<LeitorDeQr | null>(null);
    const lendo = ref(false);
    const erro = ref<string | null>(null);

    async function ligar(): Promise<void> {
        erro.value = null;

        try {
            const { default: QrScanner } = await import('qr-scanner');

            if (!video.value) {
                return;
            }

            const instancia: LeitorDeQr = new QrScanner(
                video.value,
                (leitura: { data: string }) => aoLer(leitura.data),
                {
                    highlightScanRegion: true,
                    maxScansPerSecond: 4,
                    returnDetailedScanResult: true,
                },
            );

            leitor.value = instancia;
            await instancia.start();
            lendo.value = true;
        } catch (falha) {
            leitor.value?.destroy();
            leitor.value = null;
            erro.value = motivoDaFalha(falha);
            lendo.value = false;
        }
    }

    function desligar(): void {
        leitor.value?.stop();
        lendo.value = false;
    }

    onBeforeUnmount(() => leitor.value?.destroy());

    return { video, lendo, erro, ligar, desligar };
}
