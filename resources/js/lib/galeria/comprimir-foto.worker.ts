import { comprimirFoto } from './comprimir-foto';

/** `comprimirFoto` nunca lança, então sempre há resposta. */
addEventListener('message', async (evento: MessageEvent<Blob>) => {
    postMessage(await comprimirFoto(evento.data));
});
