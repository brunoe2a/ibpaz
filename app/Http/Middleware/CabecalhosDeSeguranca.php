<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabecalhos de seguranca de toda resposta HTML.
 *
 * Ficam aqui, e nao no nginx, por um motivo pratico: o `Content-Security-Policy`
 * precisa do nonce que o Vite gera a cada requisicao, e o nginx nao tem como
 * saber esse valor. Manter os outros cabecalhos junto evita a pergunta "onde
 * esta o X-Frame-Options?" — a resposta e sempre esta classe.
 */
class CabecalhosDeSeguranca
{
    public function handle(Request $request, Closure $next): Response
    {
        // Precisa ser antes do `$next()`: o Blade ja renderiza as tags do Vite
        // com este nonce.
        $nonce = Vite::useCspNonce();

        $resposta = $next($request);

        $resposta->headers->set('X-Content-Type-Options', 'nosniff');
        $resposta->headers->set('X-Frame-Options', 'DENY');
        $resposta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // O sistema nao usa camera, microfone nem geolocalizacao.
        $resposta->headers->set(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), interest-cohort=()',
        );

        // HSTS so faz sentido — e so e valido — sobre HTTPS.
        if ($request->secure()) {
            $resposta->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
            );
        }

        if ($this->devePublicarCsp()) {
            $resposta->headers->set('Content-Security-Policy', $this->csp($nonce, $request));
        }

        return $resposta;
    }

    /**
     * Em `npm run dev` o Vite serve os assets de outra origem e injeta codigo
     * proprio — uma CSP fechada quebraria o desenvolvimento sem proteger nada,
     * porque a maquina do dev nao esta exposta.
     */
    private function devePublicarCsp(): bool
    {
        return ! Vite::isRunningHot();
    }

    private function csp(string $nonce, Request $request): string
    {
        $diretivas = [
            "default-src 'self'",

            // Scripts: so os do proprio build, marcados com o nonce da
            // requisicao. Sem `unsafe-inline` e sem `unsafe-eval`.
            "script-src 'self' 'nonce-{$nonce}'",

            // Estilos precisam de `unsafe-inline`: o Vue aplica `:style` nos
            // componentes (cor do evento no calendario, altura do grafico) e o
            // Blade tem o `<style>` que evita o flash de tema claro. Como nao
            // ha nonce nesta diretiva, o `unsafe-inline` continua valendo.
            "style-src 'self' 'unsafe-inline'",

            // `data:` para os PDFs e icones embutidos; `https:` para as fotos
            // de membro servidas pelo S3.
            "img-src 'self' data: blob: https:",

            "font-src 'self' data:",
            "connect-src 'self'",

            // Nada de plugin, nada de <base> trocado, e o formulario so posta
            // para o proprio sistema.
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",

            // Ninguem embute o IBPaz num iframe — vale junto com o
            // X-Frame-Options, para os browsers que so entendem um dos dois.
            "frame-ancestors 'none'",
        ];

        if ($request->secure()) {
            $diretivas[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $diretivas);
    }
}
