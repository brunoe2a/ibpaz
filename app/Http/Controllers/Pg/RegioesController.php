<?php

namespace App\Http\Controllers\Pg;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pg\Concerns\RecorteDoPg;
use App\Models\PgRegiao;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Pg\AcessoAoPg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class RegioesController extends Controller
{
    use RecorteDoPg;

    public function __construct(private readonly AcessoAoPg $acesso) {}

    public function update(Request $request, PgRegiao $regiao): RedirectResponse
    {
        $congregacao = $this->garantirRegiao($request, $regiao);

        $regiao->update($request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'supervisor_membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $congregacao)],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Região atualizada.']);

        return back();
    }

    /** PG encerrado ou excluido tambem conta: o historico dele aponta para a regiao. */
    public function destroy(Request $request, PgRegiao $regiao): RedirectResponse
    {
        $this->garantirRegiao($request, $regiao);

        if ($regiao->grupos()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['regiao' => 'Esta região tem PG vinculado. Mude o PG de região antes.']);
        }

        $regiao->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Região excluída.']);

        return back();
    }

    private function garantirRegiao(Request $request, PgRegiao $regiao): int
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();
        $congregacao = $regiao->rede?->congregacao_id;
        abort_if($congregacao === null, 404);
        abort_unless($usuario->veTodasCongregacoes() || $congregacao === $usuario->congregacao_id, 403);

        return $congregacao;
    }
}
