import { describe, expect, it, vi } from 'vitest';
import { dimensoesReduzidas } from './comprimir-foto';
import type { ResultadoCompressao } from './comprimir-foto';
import { executarFila } from './fila-de-fotos';
import type { DependenciasDaFila, ItemDaFila } from './fila-de-fotos';

const blob = new Blob(['x']);
const comprimida: ResultadoCompressao = {
    ok: true,
    blob,
    largura: 10,
    altura: 10,
};

function item(chave: string): ItemDaFila {
    return {
        chave,
        arquivo: new File(['x'], `${chave}.jpg`),
        situacao: 'aguardando',
    };
}

function dependencias(
    mudancas: Partial<DependenciasDaFila> = {},
): DependenciasDaFila {
    return {
        comprimir: vi.fn(async () => comprimida),
        enviar: vi.fn(async () => ({ ok: true, status: 201, id: 1 })),
        esperar: vi.fn(async () => undefined),
        atualizar: vi.fn(),
        ...mudancas,
    };
}

describe('dimensoesReduzidas', () => {
    it('reduz pelo lado maior e mantém a proporção', () => {
        expect(dimensoesReduzidas(3000, 6000)).toEqual({
            largura: 1000,
            altura: 2000,
        });
    });

    it('não amplia foto pequena', () => {
        expect(dimensoesReduzidas(800, 600)).toEqual({
            largura: 800,
            altura: 600,
        });
    });
});

describe('executarFila', () => {
    it('envia e soma as sugestões', async () => {
        const d = dependencias({ analisar: vi.fn(async () => 2) });

        const resumo = await executarFila([item('a'), item('b')], d);

        expect(resumo).toEqual({ enviadas: 2, falhas: 0, sugestoes: 4 });
    });

    it('foto que não abre falha sozinha e a fila continua', async () => {
        const comprimir = vi
            .fn<DependenciasDaFila['comprimir']>()
            .mockResolvedValueOnce({ ok: false, motivo: 'ilegivel' })
            .mockResolvedValueOnce(comprimida);

        const resumo = await executarFila(
            [item('a'), item('b')],
            dependencias({ comprimir }),
        );

        expect(resumo).toMatchObject({ enviadas: 1, falhas: 1 });
    });

    it('repete falha passageira', async () => {
        const enviar = vi
            .fn<DependenciasDaFila['enviar']>()
            .mockResolvedValueOnce({ ok: false, status: 503 })
            .mockResolvedValueOnce({ ok: true, status: 201, id: 9 });
        const d = dependencias({ enviar });

        const resumo = await executarFila([item('a')], d);

        expect(enviar).toHaveBeenCalledTimes(2);
        expect(d.esperar).toHaveBeenCalledWith(2000);
        expect(resumo.enviadas).toBe(1);
    });

    it('não repete recusa do servidor', async () => {
        const enviar = vi.fn(async () => ({
            ok: false,
            status: 422,
            erro: 'Inválida',
        }));

        const resumo = await executarFila(
            [item('a')],
            dependencias({ enviar }),
        );

        expect(enviar).toHaveBeenCalledTimes(1);
        expect(resumo.falhas).toBe(1);
    });

    it('falha do modelo não perde a foto e desliga a análise do resto do lote', async () => {
        const analisar = vi.fn(async () => {
            throw new Error('modelo');
        });

        const resumo = await executarFila(
            [item('a'), item('b')],
            dependencias({ analisar }),
        );

        expect(analisar).toHaveBeenCalledTimes(1);
        expect(resumo).toMatchObject({ enviadas: 2, falhas: 0 });
    });
});
