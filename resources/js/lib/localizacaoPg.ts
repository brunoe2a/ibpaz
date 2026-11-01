/**
 * Links de um PG com coordenadas. A tela só chama isto para quem pode ver o
 * endereço, porque o ponto é a casa de alguém.
 */
export function linkDoWaze(lat: string | number, lng: string | number): string {
    return `https://waze.com/ul?ll=${lat},${lng}&navigate=yes`;
}

/** Sem número: quem compartilha escolhe a conversa no WhatsApp. */
export function linkDoWhatsApp(
    nome: string,
    lat: string | number,
    lng: string | number,
): string {
    const texto = `PG ${nome}: https://www.google.com/maps/search/?api=1&query=${lat},${lng}`;

    return `https://wa.me/?text=${encodeURIComponent(texto)}`;
}
