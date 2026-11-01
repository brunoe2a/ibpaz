<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\ContaFinanceira;
use App\Models\ExtratoLinha;
use App\Models\Lancamento;
use App\Models\PlanoConta;
use App\Services\Financeiro\ConciliarExtrato;
use App\Services\Financeiro\ImportarExtrato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ConciliacaoController extends Controller
{
    public function __construct(private readonly ConciliarExtrato $conciliacao) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $contas = ContaFinanceira::query()->visiveisPara($usuario)->where('ativa', true)->orderBy('nome')->get();
        $conta = $contas->firstWhere('id', $request->integer('conta_id')) ?? $contas->first();
        $status = (string) $request->query('status', ExtratoLinha::PENDENTE);

        return inertia('Financeiro/Conciliacao', [
            'contas' => array_values($contas->map(fn (ContaFinanceira $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all()),
            'filtros' => ['conta_id' => (string) ($conta->id ?? ''), 'status' => $status],
            'resumo' => $conta === null ? null : $this->conciliacao->resumo($conta),
            'linhas' => $conta === null ? null : ExtratoLinha::query()
                ->where('conta_id', $conta->id)
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->with('lancamento:id,descricao,data_pagamento,valor')
                ->orderByDesc('data')
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (ExtratoLinha $linha): array => [
                    'id' => $linha->id,
                    'data' => $linha->data->toDateString(),
                    'descricao' => $linha->descricao,
                    'valor' => (float) $linha->valor,
                    'status' => $linha->status,
                    'motivo_ignorado' => $linha->motivo_ignorado,
                    'lancamento' => $linha->lancamento?->only(['id', 'descricao', 'valor']),
                    // So para pendente: nas conciliadas seriam consultas para nada.
                    'candidatos' => $linha->status === ExtratoLinha::PENDENTE
                        ? array_values($this->conciliacao->candidatos($linha)->map(fn (Lancamento $l): array => [
                            'id' => $l->id,
                            'descricao' => $l->descricao,
                            'data' => $l->data_pagamento?->toDateString(),
                        ])->all())
                        : [],
                ]),
            'planos' => PlanoConta::query()->where('aceita_lancamento', true)->where('automatica', false)->where('ativa', true)->orderBy('codigo')->get()
                ->map(fn (PlanoConta $p): array => ['value' => (string) $p->id, 'label' => "{$p->codigo} {$p->nome}", 'tipo' => $p->tipo])->all(),
        ]);
    }

    public function importar(Request $request, ImportarExtrato $importador): RedirectResponse
    {
        $dados = $request->validate([
            'conta_id' => ['required', 'integer', Rule::in(ContaFinanceira::query()->visiveisPara($request->user())->pluck('id'))],
            'arquivo' => ['required', 'file', 'max:5120', 'extensions:ofx,csv,txt', 'mimetypes:text/plain,text/csv,application/csv,application/octet-stream,application/x-ofx,application/vnd.intu.qfx'],
        ]);

        $arquivo = $request->file('arquivo');

        try {
            $resultado = $importador->importar(
                ContaFinanceira::query()->whereKey($dados['conta_id'])->sole(),
                (string) file_get_contents($arquivo->getRealPath()),
                $arquivo->getClientOriginalName(),
                $request->user(),
            );
        } catch (InvalidArgumentException $erro) {
            throw ValidationException::withMessages(['arquivo' => $erro->getMessage()]);
        }

        $mensagem = "{$resultado['importadas']} movimento(s) importado(s).";

        if ($resultado['ignoradas'] > 0) {
            $mensagem .= " {$resultado['ignoradas']} já existia(m).";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensagem]);

        return back();
    }

    public function conciliar(Request $request, ExtratoLinha $linha): RedirectResponse
    {
        $this->garantirAcesso($request, $linha);

        $dados = $request->validate(['lancamento_id' => ['required', 'integer', 'exists:lancamentos,id']]);
        $this->conciliacao->conciliar($linha, Lancamento::query()->whereKey($dados['lancamento_id'])->sole());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Linha conciliada.']);

        return back();
    }

    public function desfazer(Request $request, ExtratoLinha $linha): RedirectResponse
    {
        $this->garantirAcesso($request, $linha);

        $this->conciliacao->desconciliar($linha);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conciliação desfeita.']);

        return back();
    }

    public function ignorar(Request $request, ExtratoLinha $linha): RedirectResponse
    {
        $this->garantirAcesso($request, $linha);

        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255']]);
        $this->conciliacao->ignorar($linha, $dados['motivo']);

        return back();
    }

    public function lancar(Request $request, ExtratoLinha $linha): RedirectResponse
    {
        $this->garantirAcesso($request, $linha);

        $tipo = (float) $linha->valor < 0 ? 'despesa' : 'receita';

        $dados = $request->validate([
            'plano_conta_id' => [
                'required', 'integer',
                Rule::exists('plano_contas', 'id')->where(fn ($q) => $q
                    ->where('tipo', $tipo)->where('aceita_lancamento', true)->where('automatica', false)->where('ativa', true)),
            ],
        ]);

        $this->conciliacao->criarLancamento($linha, (int) $dados['plano_conta_id'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento criado e conciliado.']);

        return back();
    }

    private function garantirAcesso(Request $request, ExtratoLinha $linha): void
    {
        abort_unless(ContaFinanceira::query()->visiveisPara($request->user())->whereKey($linha->conta_id)->exists(), 403);
    }
}
