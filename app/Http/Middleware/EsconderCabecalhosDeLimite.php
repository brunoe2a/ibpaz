<?php

namespace App\Http\Middleware;

use Closure;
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
 * **So precisa de um caminho, nao de um `try/catch`.** Quando `ThrottleRequests`
 * bate o teto, ele lanca `ThrottleRequestsException` — mas essa excecao nunca
 * chega ate aqui como excecao. `Illuminate\Routing\Pipeline` envolve **cada
 * pipe individualmente** num try/catch proprio (`Pipeline::carry()`), e quem
 * throttle joga a excecao e capturada ali mesmo, na fatia do proprio
 * `ThrottleRequests` — `Pipeline::handleException()` ja a renderiza numa
 * `Response` normal (via o `ExceptionHandler` do container) antes de devolver
 * o controle para quem chamou `$next()`. Ou seja: o 429 chega aqui do mesmo
 * jeito que uma resposta de sucesso chega — como `Response` comum — e o mesmo
 * `foreach` abaixo cobre os dois casos. (Uma versao anterior desta classe
 * tinha um `catch (ThrottleRequestsException)` que nunca era alcancado —
 * removido depois que a revisao de seguranca provou isso com um probe direto
 * no pipeline.)
 *
 * Precisa envolver o `ThrottleRequests` mesmo assim, para que o `$next()`
 * abaixo so retorne DEPOIS que o throttle (sucesso ou 429) ja processou e
 * adicionou seus proprios cabecalhos — sao eles que este middleware remove.
 * **Listar esta classe antes de `throttle:*` no array de middleware da rota
 * nao basta**: o Kernel do Laravel tem uma lista de prioridade fixa que forca
 * `ThrottleRequests` a rodar cedo (mais "por fora") independente da ordem
 * escrita na rota. A garantia de verdade e o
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
        $response = $next($request);

        foreach (self::CABECALHOS as $cabecalho) {
            $response->headers->remove($cabecalho);
        }

        return $response;
    }
}
