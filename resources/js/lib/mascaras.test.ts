import { describe, expect, it } from 'vitest';
import { formatarCpf } from '@/lib/mascaras';

describe('formatarCpf', () => {
    it('formata 11 dígitos', () => {
        expect(formatarCpf('00474330192')).toBe('004.743.301-92');
    });

    it('formata parcialmente enquanto a pessoa digita', () => {
        expect(formatarCpf('004')).toBe('004');
        expect(formatarCpf('004743')).toBe('004.743');
        expect(formatarCpf('00474330')).toBe('004.743.30');
    });

    it('ignora o que não for dígito e não passa de 11', () => {
        expect(formatarCpf('004.743.301-92')).toBe('004.743.301-92');
        expect(formatarCpf('004743301923456')).toBe('004.743.301-92');
    });

    it('devolve vazio para nulo', () => {
        expect(formatarCpf(null)).toBe('');
        expect(formatarCpf(undefined)).toBe('');
    });
});
