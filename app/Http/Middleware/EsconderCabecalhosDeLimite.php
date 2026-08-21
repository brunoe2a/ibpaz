<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tira os cabecalhos `X-RateLimit-*` das respostas do link publico de
 * pre-cadastro.
 *
 * O limitador `pre-cadastro-identificacao` e chaveado por CPF de proposito —
 * e o que encarece testar CPFs alheios (ver FortifyServiceProvider). Mas o
 * `ThrottleRequests` do Laravel publica o contador restante do limite mais
 * apertado em `X-RateLimit-Remaining`/`X-RateLimit-Limit`/`X-RateLimit-Reset`
 * em **toda** resposta, inclusive nas que nao bateram no teto. Um visitante
 * anonimo que submeta um CPF uma unica vez e leia um remaining menor que o
 * teto aprende que **outra pessoa** usou aquele CPF recentemente — um canal
 * lateral entre visitantes anonimos, no unico endpoint cujo proposito inteiro
 * e nao vazar nada sobre quem e membro. Este middleware fecha esse canal sem
 * mexer no chaveamento (que esta certo: por IP sozinho nao encareceria
 * testar uma lista de CPFs).
 *
 * Precisa envolver o `ThrottleRequests` — so assim o `catch` abaixo intercepta
 * a excecao que ele lanca ao bater o teto, e o `$next($request)` do caminho
 * feliz ja volta com os cabecalhos dele adicionados para eu remover. **Listar
 * esta classe antes de `throttle:*` no array de middleware da rota nao
 * basta**: o Kernel do Laravel tem uma lista de prioridade fixa que forca
 * `ThrottleRequests` a rodar cedo (mais "por fora") independente da ordem
 * escrita na rota — foi o que aconteceu aqui antes desta classe entrar
 * tambem na lista. A garantia de verdade e o
 * `prependToPriorityList(before: ThrottleRequests::class, ...)` em
 * `bootstrap/app.php`.
 *
 * `Retry-After` continua passando: e cabecalho HTTP padrao (nao tem o prefixo
 * `X-RateLimit-`) e o proprio cliente que fez a requisicao precisa dele para
 * saber quando tentar de novo.
 */
class EsconderCabecalhosDeLimite
{
    /** @var list<string> */
    private const CABECALHOS = ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset'];

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (ThrottleRequestsException $excecao) {
            throw new ThrottleRequestsException(
                message: $excecao->getMessage(),
                previous: $excecao,
                headers: $this->semCabecalhosDeLimite($excecao->getHeaders()),
            );
        }

        foreach (self::CABECALHOS as $cabecalho) {
            $response->headers->remove($cabecalho);
        }

        return $response;
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function semCabecalhosDeLimite(array $headers): array
    {
        return array_diff_key($headers, array_flip(self::CABECALHOS));
    }
}
