<?php

namespace App\Http\Controllers\Patrimonio;

use App\Http\Controllers\Controller;
use App\Models\ContaPagar;
use App\Models\Lancamento;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Patrimonio\CadastroDeBens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TombamentoController extends Controller
{
    public function __construct(private readonly CadastroDeBens $cadastro) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();

        return inertia('Patrimonio/Tombamento', [
            'itens' => array_values($this->cadastro->aguardando($usuario)->with('plano:id,nome')->orderBy('data_pagamento')->get()
                ->map(fn (Lancamento $l): array => [
                    'id' => $l->id,
                    'descricao' => $l->descricao,
                    'valor' => $l->valor,
                    'data' => ($l->data_pagamento ?? $l->data_competencia)->toDateString(),
                    'documento' => $l->documento,
                    'plano' => $l->plano?->nome,
                    'fornecedor' => $l->origem_type === (new ContaPagar)->getMorphClass()
                        ? ContaPagar::query()->with('fornecedor:id,nome')->find($l->origem_id)?->fornecedor?->nome
                        : null,
                    'congregacao_id' => $l->congregacao_id,
                ])->all()),
            'opcoes' => BemController::opcoes($usuario),
        ]);
    }

    public function tombar(Request $request, Lancamento $lancamento): RedirectResponse
    {
        abort_unless(Lancamento::query()->visiveisPara($request->user())->whereKey($lancamento->id)->exists(), 404);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'categoria_id' => ['required', 'integer', 'exists:patrimonio_categorias,id'],
            'setor_id' => ['required', 'integer', new PertenceAMesmaCongregacao('setores', $lancamento->congregacao_id, 'O setor é de outra congregação.')],
            'unidades' => ['required', 'integer', 'min:1', 'max:200'],
        ]);

        $bens = $this->cadastro->tombar($lancamento, array_diff_key($dados, ['unidades' => true]), (int) $dados['unidades'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => count($bens).' bem(ns) tombado(s).']);

        return back();
    }
}
