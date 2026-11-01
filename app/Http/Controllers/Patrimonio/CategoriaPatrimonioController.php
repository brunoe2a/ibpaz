<?php

namespace App\Http\Controllers\Patrimonio;

use App\Http\Controllers\Controller;
use App\Models\Bem;
use App\Models\FinanceiroConfiguracao;
use App\Models\PatrimonioCategoria;
use App\Models\PlanoConta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoriaPatrimonioController extends Controller
{
    public function index(): Response
    {
        $configuracao = FinanceiroConfiguracao::atual();

        return inertia('Patrimonio/Categorias', [
            'categorias' => PatrimonioCategoria::query()->orderBy('nome')->get()->all(),
            'tipos' => collect(PatrimonioCategoria::TIPOS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'planos' => PlanoConta::query()->where('tipo', 'receita')->where('aceita_lancamento', true)->where('ativa', true)->orderBy('codigo')->get(['id', 'codigo', 'nome'])
                ->map(fn (PlanoConta $p): array => ['value' => (string) $p->id, 'label' => "{$p->codigo} {$p->nome}"])->all(),
            'configuracao' => $configuracao === null ? null : [
                'alcada' => $configuracao->patrimonio_alcada_baixa,
                'plano_venda_id' => $configuracao->patrimonio_plano_venda_id === null ? null : (string) $configuracao->patrimonio_plano_venda_id,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PatrimonioCategoria::create($this->validar($request));

        return back();
    }

    public function update(Request $request, PatrimonioCategoria $categoria): RedirectResponse
    {
        $categoria->update([...$this->validar($request), 'ativa' => $request->boolean('ativa', true)]);

        return back();
    }

    public function destroy(PatrimonioCategoria $categoria): RedirectResponse
    {
        if (Bem::withTrashed()->where('categoria_id', $categoria->id)->exists()) {
            $categoria->update(['ativa' => false]);
            Inertia::flash('toast', ['type' => 'info', 'message' => 'A categoria tem bens e foi inativada.']);

            return back();
        }

        $categoria->delete();

        return back();
    }

    public function configurar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'alcada' => ['nullable', 'numeric', 'min:0'],
            'plano_venda_id' => ['nullable', 'integer', Rule::exists('plano_contas', 'id')->where('tipo', 'receita')],
        ]);

        $configuracao = FinanceiroConfiguracao::atual();
        abort_if($configuracao === null, 422, 'Configure o financeiro primeiro.');

        $configuracao->update(['patrimonio_alcada_baixa' => $dados['alcada'] ?? null, 'patrimonio_plano_venda_id' => $dados['plano_venda_id'] ?? null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuração salva.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::in(array_keys(PatrimonioCategoria::TIPOS))],
            'vida_util_meses' => ['required', 'integer', 'min:0', 'max:1200'],
        ]);
    }
}
