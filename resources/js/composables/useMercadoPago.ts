type BrickController = { unmount: () => void };

export type DadosDoCartao = {
    token: string;
    payment_method_id: string;
    payer: {
        email: string;
        identification: { type: string; number: string };
    };
};

type Bricks = {
    create: (
        tipo: 'cardPayment',
        container: string,
        opcoes: {
            initialization: { amount: number };
            customization: { paymentMethods: { maxInstallments: number } };
            callbacks: {
                onReady: () => void;
                onError: (erro: unknown) => void;
                onSubmit: (
                    dados: DadosDoCartao,
                    adicionais?: { paymentTypeId?: string },
                ) => Promise<void>;
            };
        },
    ) => Promise<BrickController>;
};

declare global {
    interface Window {
        MercadoPago?: new (
            chave: string,
            opcoes: { locale: string },
        ) => { bricks: () => Bricks };
    }
}

const URL_DO_SDK = 'https://sdk.mercadopago.com/js/v2';

let carregamento: Promise<void> | null = null;

function carregarSdk(): Promise<void> {
    carregamento ??= new Promise<void>((resolve, reject) => {
        const script = document.createElement('script');

        script.src = URL_DO_SDK;
        script.onload = () => resolve();
        script.onerror = () => {
            carregamento = null;
            reject(new Error('SDK do Mercado Pago indisponível.'));
        };

        document.head.appendChild(script);
    });

    return carregamento;
}

/** O script precisa vir do Mercado Pago: empacotar uma cópia dele aqui não é permitido. */
export async function criarBricks(chavePublica: string): Promise<Bricks> {
    await carregarSdk();

    if (!window.MercadoPago) {
        throw new Error('SDK do Mercado Pago indisponível.');
    }

    return new window.MercadoPago(chavePublica, { locale: 'pt-BR' }).bricks();
}
