/**
 * Data de hoje em `YYYY-MM-DD`, no fuso da igreja.
 *
 * `toISOString()` responde em UTC: em Cuiabá, depois das 20h, já seria amanhã.
 */
export function hojeIso(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'America/Cuiaba',
    }).format(new Date());
}
