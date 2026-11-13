<?php

use App\Http\Middleware\AutenticarTokenDoSite;
use App\Http\Middleware\CabecalhosDeSeguranca;
use App\Http\Middleware\EsconderCabecalhosDeLimite;
use App\Http\Middleware\GarantirUsuarioAtivo;
use App\Http\Middleware\GarantirVinculoDeMembro;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Http\Middleware\RespostaDoSite;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // O Traefik do EasyPanel termina o TLS e conversa com o container em HTTP,
        // sinalizando o esquema original no X-Forwarded-Proto. Sem confiar no proxy,
        // `$request->secure()` e falso e todas as URLs saem em http:// — inclusive as
        // dos assets, que a CSP entao bloqueia por serem outra origem (`'self'` compara
        // o esquema tambem). Foi o que derrubou o visual no deploy de 2026-08-18.
        //
        // As faixas privadas cobrem qualquer rede Docker. Nao usamos `'*'` de proposito:
        // aceitar X-Forwarded-For de qualquer origem deixaria o IP do log de acesso
        // (LGPD) e o rate limiting por IP a merce de quem forjasse o cabecalho.
        $middleware->trustProxies(at: [
            '127.0.0.1',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->validateCsrfTokens(except: ['webhooks/mercadopago', 'descadastro/*']);

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'usuario.ativo' => GarantirUsuarioAtivo::class,
            'sem-cabecalhos-limite' => EsconderCabecalhosDeLimite::class,
            'noindex' => NoIndex::class,
            'membro.vinculado' => GarantirVinculoDeMembro::class,
            'site.token' => AutenticarTokenDoSite::class,
            'site.congregacao' => ResolverCongregacaoDoSite::class,
            'site.resposta' => RespostaDoSite::class,
        ]);

        // O Kernel tem uma lista de prioridade fixa (nao a lista vazia que
        // `Middleware::$priority` sugere) onde `ThrottleRequests` ja vem
        // marcado para rodar cedo, "por fora" da maioria dos middlewares —
        // inclusive dos que a rota lista antes dele. Sem isto,
        // `EsconderCabecalhosDeLimite` acabava executando *depois* do
        // throttle mesmo vindo primeiro no array da rota, e os cabecalhos que
        // ele deveria remover ja nao estavam mais visiveis nesse ponto.
        $middleware->prependToPriorityList(
            before: ThrottleRequests::class,
            prepend: EsconderCabecalhosDeLimite::class,
        );

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            CabecalhosDeSeguranca::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // API do site: erro em JSON pt-BR e sem detalhe interno. O 404 do Laravel
        // traz o nome da classe do model ("No query results for model [App\Models\...]")
        // e o da rota traz o caminho, mesmo com APP_DEBUG desligado. A mensagem de
        // `abort(404, '...')` escrita pelo sistema (congregacao invalida) fica.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();
            $propria = $e->getMessage();
            $doSistema = $e->getPrevious() === null && $propria !== '' && ! str_starts_with($propria, 'The route ');

            $mensagem = match ($status) {
                404 => $doSistema ? $propria : 'Registro não encontrado.',
                405 => 'Método não permitido.',
                429 => 'Muitas requisições. Tente de novo em instantes.',
                default => null,
            };

            return $mensagem === null ? null : response()->json(['message' => $mensagem], $status, $e->getHeaders());
        });

        // 403/404/500 viram paginas Inertia com o visual do sistema — sem isso o
        // usuario sem permissao cai na tela crua do Symfony e perde o contexto
        // (menu, tema, botao de voltar).
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request) {
            if ($request->expectsJson() || ! $request->header('X-Inertia')) {
                return $response;
            }

            if (! in_array($response->getStatusCode(), [403, 404, 419, 429, 500, 503], true)) {
                return $response;
            }

            return inertia('Erro', ['status' => $response->getStatusCode()])
                ->toResponse($request)
                ->setStatusCode($response->getStatusCode());
        });
    })->create();
