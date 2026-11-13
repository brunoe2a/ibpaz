<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\SiteToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Tokens da API do site. O texto do token existe uma unica vez, no flash da
 * resposta que o cria: nao vai para log, activity log nem prop persistente.
 */
class TokenController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
        ], [], ['nome' => 'nome do token']);

        ['token' => $token, 'texto' => $texto] = SiteToken::gerar($dados['nome'], $request->user());

        Inertia::flash('token_gerado', ['nome' => $token->nome, 'texto' => $texto]);

        return back();
    }

    public function revogar(SiteToken $token): RedirectResponse
    {
        if ($token->revogado_em === null) {
            $token->revogar();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Token revogado. O site que o usava perdeu o acesso.']);

        return back();
    }
}
