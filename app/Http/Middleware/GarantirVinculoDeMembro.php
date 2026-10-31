<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O portal vale pelo vínculo do usuário com uma ficha, não por permissão de
 * módulo: o pastor com ficha vê o próprio portal, o administrador sem ficha não.
 */
class GarantirVinculoDeMembro
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->membro === null, 403);

        return $next($request);
    }
}
