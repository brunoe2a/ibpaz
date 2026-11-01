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

        // So a tela da portaria usa camera. Nenhuma usa microfone ou geolocalizacao.
        $camera = $request->routeIs('portaria.show', 'infantil.checkin', 'patrimonio.inventarios.conferencia') ? 'camera=(self)' : 'camera=()';

        $resposta->headers->set(
            'Permissions-Policy',
            $camera.', microphone=(), geolocation=(), interest-cohort=()',
        );

        // HSTS so faz sentido — e so e valido — sobre HTTPS.
        if ($request->secure()) {
            $resposta->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
            );
        }

        $resposta->headers->set('Content-Security-Policy', $this->csp($nonce, $request));

        return $resposta;
    }

    /**
     * Origem do servidor de desenvolvimento do Vite, quando ele está no ar.
     *
     * A CSP é publicada **sempre**, inclusive em desenvolvimento — desligá-la
     * ali deixava a suíte de testes refém de um arquivo `public/hot` esquecido:
     * bastava um `npm run dev` mal encerrado para os testes de CSP passarem a
     * verificar uma resposta sem cabeçalho nenhum. Em vez de desligar, a
     * política ganha a origem do dev server.
     */
    private function origemDoVite(): ?string
    {
        if (! Vite::isRunningHot()) {
            return null;
        }

        $hot = @file_get_contents(public_path('hot'));

        return $hot === false ? null : trim($hot);
    }

    private function csp(string $nonce, Request $request): string
    {
        $vite = $this->origemDoVite();
        $extra = $vite === null ? '' : ' '.$vite;

        // Só nas telas de pagamento, todas elas: o Inertia troca de página sem
        // recarregar o documento, então vale a política da primeira tela aberta.
        $pagamento = $request->routeIs('inscricao-evento.*', 'contribuicao.*');
        $estaticos = $pagamento ? ' https://*.mlstatic.com' : '';

        $diretivas = [
            "default-src 'self'{$extra}",

            // Scripts: so os do proprio build, marcados com o nonce da
            // requisicao. Sem `unsafe-inline` e sem `unsafe-eval`.
            "script-src 'self' 'nonce-{$nonce}'{$extra}".($pagamento ? ' https://sdk.mercadopago.com https://*.mlstatic.com' : ''),

            // Estilos precisam de `unsafe-inline`: o Vue aplica `:style` nos
            // componentes (cor do evento no calendario, altura do grafico) e o
            // Blade tem o `<style>` que evita o flash de tema claro. Como nao
            // ha nonce nesta diretiva, o `unsafe-inline` continua valendo.
            "style-src 'self' 'unsafe-inline'{$extra}{$estaticos}",

            // `data:` para os PDFs e icones embutidos; `https:` para as fotos
            // de membro servidas pelo S3.
            "img-src 'self' data: blob: https:{$extra}",

            "font-src 'self' data:{$extra}{$estaticos}",

            // Em desenvolvimento, o HMR do Vite conversa por WebSocket — sem
            // `ws:` a tela nao recarrega sozinha ao salvar um arquivo.
            'connect-src '.($vite === null
                ? "'self'"
                : "'self' {$vite} ".str_replace('http', 'ws', $vite))
                .($pagamento ? ' https://*.mercadopago.com https://*.mercadolibre.com https://*.mlstatic.com' : ''),

            // Os campos do cartão são iframes do Mercado Pago.
            ...($pagamento ? ['frame-src https://*.mercadopago.com https://*.mercadolibre.com'] : []),

            // O decodificador de QR roda num worker criado a partir de um blob.
            ...($request->routeIs('portaria.show', 'infantil.checkin', 'patrimonio.inventarios.conferencia') ? ["worker-src 'self' blob:"] : []),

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
