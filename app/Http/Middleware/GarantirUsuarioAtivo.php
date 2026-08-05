<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Desativar um usuario tem que valer imediatamente.
 *
 * Sem isto, quem foi desativado continuaria navegando ate a sessao expirar —
 * o registro `ativo = false` so surtiria efeito no proximo login.
 */
class GarantirUsuarioAtivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario !== null && ! $usuario->ativo) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Seu acesso foi desativado. Procure a secretaria da igreja.',
            ]);
        }

        return $next($request);
    }
}
