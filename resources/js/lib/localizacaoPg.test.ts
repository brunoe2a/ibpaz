import { describe, expect, it } from 'vitest';
import { linkDoWaze, linkDoWhatsApp } from './localizacaoPg';

describe('links de localização do PG', () => {
    it('abre o Waze nas coordenadas', () => {
        expect(linkDoWaze('-15.6', '-56.1')).toBe(
            'https://waze.com/ul?ll=-15.6,-56.1&navigate=yes',
        );
    });

    it('monta o wa.me sem número e com o texto escapado', () => {
        const link = linkDoWhatsApp('Fé & Vida', '-15.6', '-56.1');

        expect(link.startsWith('https://wa.me/?text=')).toBe(true);
        expect(decodeURIComponent(link.split('text=')[1])).toContain(
            'PG Fé & Vida: https://www.google.com/maps',
        );
    });
});
