<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabecalhos das respostas da API do site.
 *
 * `private`: a resposta so existe para quem tem o token, entao cache
 * compartilhado (proxy, CDN) nao pode guarda-la. O navegador pode reaproveitar
 * por 5 minutos. `noindex` impede buscador de indexar a API se alguem linkar.
 */
class RespostaDoSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        if ($response->getStatusCode() === 200) {
            $response->setPrivate();
            $response->setMaxAge(300);
        }

        return $response;
    }
}
