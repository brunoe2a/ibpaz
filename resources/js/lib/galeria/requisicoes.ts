/**
 * `fetch` com o token CSRF do Laravel. A fila de fotos não usa o `router` do
 * Inertia porque precisa da resposta de cada foto sem recarregar a página.
 */
function tokenCsrf(): string {
    const achado = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return achado ? decodeURIComponent(achado[1]) : '';
}

export function postar(
    url: string,
    corpo: FormData | object,
): Promise<Response> {
    const ehFormulario = corpo instanceof FormData;

    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': tokenCsrf(),
            ...(ehFormulario ? {} : { 'Content-Type': 'application/json' }),
        },
        body: ehFormulario ? corpo : JSON.stringify(corpo),
    });
}
