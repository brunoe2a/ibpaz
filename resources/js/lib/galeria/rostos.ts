/**
 * Encontra rostos numa imagem e calcula o descritor de cada um, no navegador.
 *
 * A foto não sai daqui para serviço de terceiros: o modelo roda na máquina de
 * quem envia e o servidor recebe só 128 números por rosto. A biblioteca pesa, por
 * isso entra por `import()` na primeira análise e não no bundle da aplicação.
 */
import type * as FaceApiModulo from '@vladmandic/face-api';

type FaceApi = typeof FaceApiModulo;

/** O tipo publicado pela biblioteca omite estas duas funções do TensorFlow. */
type MotorTensorFlow = {
    setBackend: (nome: string) => Promise<boolean>;
    ready: () => Promise<void>;
};

export type Rosto = {
    descritor: number[];
    /** Posição na foto, em proporção do lado (0 a 1). */
    caixa: { x: number; y: number; largura: number; altura: number };
};

/** Rosto menor que isto, em pixels, é borrão: geraria descritor sem valor. */
const LADO_MINIMO_DO_ROSTO = 40;

const CONFIANCA_MINIMA = 0.5;

/** Lado maior usado na análise. Mais que isso só deixa o modelo mais lento. */
const LADO_DE_ANALISE = 1600;

let biblioteca: Promise<FaceApi> | null = null;

function carregar(): Promise<FaceApi> {
    biblioteca ??= (async () => {
        const faceapi = await import('@vladmandic/face-api');

        const motor = faceapi.tf as unknown as MotorTensorFlow;

        await motor.setBackend('webgl');
        await motor.ready();

        await Promise.all([
            faceapi.nets.ssdMobilenetv1.loadFromUri('/modelos-faciais'),
            faceapi.nets.faceLandmark68Net.loadFromUri('/modelos-faciais'),
            faceapi.nets.faceRecognitionNet.loadFromUri('/modelos-faciais'),
        ]);

        return faceapi;
    })().catch((erro: unknown) => {
        // Sem isto uma falha de rede ficaria guardada até recarregar a página.
        biblioteca = null;

        throw erro;
    });

    return biblioteca;
}

async function paraCanvas(imagem: Blob): Promise<HTMLCanvasElement> {
    const bitmap = await createImageBitmap(imagem);

    try {
        const escala = Math.min(
            1,
            LADO_DE_ANALISE / Math.max(bitmap.width, bitmap.height),
        );
        const tela = document.createElement('canvas');
        tela.width = Math.round(bitmap.width * escala);
        tela.height = Math.round(bitmap.height * escala);
        tela.getContext('2d')?.drawImage(bitmap, 0, 0, tela.width, tela.height);

        return tela;
    } finally {
        bitmap.close();
    }
}

export async function encontrarRostos(imagem: Blob): Promise<Rosto[]> {
    const faceapi = await carregar();
    const tela = await paraCanvas(imagem);

    const achados = await faceapi
        .detectAllFaces(
            tela,
            new faceapi.SsdMobilenetv1Options({
                minConfidence: CONFIANCA_MINIMA,
            }),
        )
        .withFaceLandmarks()
        .withFaceDescriptors();

    return achados
        .filter(
            ({ detection }) =>
                Math.min(detection.box.width, detection.box.height) >=
                LADO_MINIMO_DO_ROSTO,
        )
        .map(({ detection, descriptor }) => ({
            descritor: Array.from(descriptor),
            caixa: {
                x: limitar(detection.box.x / tela.width),
                y: limitar(detection.box.y / tela.height),
                largura: limitar(detection.box.width / tela.width),
                altura: limitar(detection.box.height / tela.height),
            },
        }));
}

function limitar(valor: number): number {
    return Math.min(1, Math.max(0, valor));
}
