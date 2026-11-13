<?php

namespace App\Http\Middleware;

use App\Models\SiteToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige o token do site no header `Authorization: Bearer ...`.
 *
 * So o header vale. Token na query string iria parar em log de acesso, de
 * proxy e no historico do navegador, entao `?token=` e ignorado de proposito.
 */
class AutenticarTokenDoSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $texto = $request->bearerToken();

        $token = $texto === null || $texto === ''
            ? null
            : SiteToken::query()->ativos()->where('token_hash', hash('sha256', $texto))->first();

        if ($token === null) {
            return response()->json(['message' => 'Token de acesso ausente ou inválido.'], 401);
        }

        // Atualizar o ultimo uso em toda requisicao viraria uma escrita por
        // visita ao site. A condicao no UPDATE tambem evita corrida entre
        // duas requisicoes simultaneas.
        SiteToken::query()
            ->whereKey($token->id)
            ->where(fn ($q) => $q->whereNull('ultimo_uso_em')->orWhere('ultimo_uso_em', '<=', now()->subSeconds(60)))
            ->update(['ultimo_uso_em' => now()]);

        return $next($request);
    }
}
