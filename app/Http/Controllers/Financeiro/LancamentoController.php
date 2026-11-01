<?php

namespace App\Http\Controllers\Financeiro;

use App\Enums\FormaFinanceira;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\Departamento;
use App\Models\Fundo;
use App\Models\Lancamento;
use App\Models\PlanoConta;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Financeiro\LivroCaixa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LancamentoController extends Controller
{
    public function __construct(private readonly LivroCaixa $livro) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $hoje = now('America/Cuiaba');
        $filtros = [
            'inicio' => (string) $request->query('inicio', $hoje->copy()->startOfMonth()->toDateString()),
            'fim' => (string) $request->query('fim', $hoje->copy()->endOfMonth()->toDateString()),
            'conta_id' => (string) $request->query('conta_id', ''),
            'plano_conta_id' => (string) $request->query('plano_conta_id', ''),
            'fundo_id' => (string) $request->query('fundo_id', ''),
            'departamento_id' => (string) $request->query('departamento_id', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $consulta = Lancamento::query()
            ->visiveisPara($usuario)
            ->whereBetween('data_competencia', [$filtros['inicio'], $filtros['fim']])
            ->when($filtros['conta_id'] !== '', fn (Builder $q) => $q->where('conta_id', $filtros['conta_id']))
            ->when($filtros['plano_conta_id'] !== '', fn (Builder $q) => $q->where('plano_conta_id', $filtros['plano_conta_id']))
            ->when($filtros['fundo_id'] !== '', fn (Builder $q) => $q->where('fundo_id', $filtros['fundo_id']))
            ->when($filtros['departamento_id'] !== '', fn (Builder $q) => $q->where('departamento_id', $filtros['departamento_id']))
            ->when($filtros['status'] !== '', fn (Builder $q) => $q->where('status', $filtros['status']));

        // Totais do filtro inteiro, sem transferencia: ela nao e entrada nem saida de verdade.
        $efetivos = (clone $consulta)->efetivos()->whereNull('transferencia_id');
        $entradas = Lancamento::saldoEmCentavos((clone $efetivos)->where('tipo', 'entrada'));
        $saidas = -Lancamento::saldoEmCentavos((clone $efetivos)->where('tipo', 'saida'));

        $pagina = $consulta
            ->with(['conta:id,nome', 'plano:id,codigo,nome', 'fundo:id,nome', 'departamento:id,nome'])
            ->orderByDesc('data_competencia')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Lancamento $lancamento): array => [
                'id' => $lancamento->id,
                'data_competencia' => $lancamento->data_competencia->toDateString(),
                'descricao' => $lancamento->descricao,
                'documento' => $lancamento->documento,
                'tipo' => $lancamento->tipo,
                'valor' => $lancamento->valor,
                'status' => $lancamento->status,
                'status_rotulo' => Lancamento::ROTULOS_STATUS[$lancamento->status],
                'conta_nome' => $lancamento->conta?->nome,
                'plano_nome' => $lancamento->plano === null ? 'Transferência' : "{$lancamento->plano->codigo} {$lancamento->plano->nome}",
                'fundo_nome' => $lancamento->fundo?->nome,
                'departamento_nome' => $lancamento->departamento?->nome,
                'pode_estornar' => $lancamento->status === Lancamento::REALIZADO && $lancamento->estorno_de_id === null && ! $lancamento->veioDeEvento(),
                'pode_baixar' => $lancamento->status === Lancamento::PREVISTO,
            ]);

        return inertia('Financeiro/Lancamentos', [
            'lancamentos' => $pagina,
            'filtros' => $filtros,
            'totais' => ['entradas' => $entradas / 100, 'saidas' => $saidas / 100, 'saldo' => ($entradas - $saidas) / 100],
            'opcoes' => $this->opcoes($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);

        $this->livro->registrar($dados, $request->user(), $request->boolean('confirmar_fundo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento registrado.']);

        return back();
    }

    public function baixar(Request $request, Lancamento $lancamento): RedirectResponse
    {
        $this->garantirAcesso($request, $lancamento);

        $dados = $request->validate(['data_pagamento' => ['required', 'date']]);
        $this->livro->baixar($lancamento, $dados['data_pagamento'], $request->user(), $request->boolean('confirmar_fundo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento baixado.']);

        return back();
    }

    public function estornar(Request $request, Lancamento $lancamento): RedirectResponse
    {
        $this->garantirAcesso($request, $lancamento);

        // O estorno do espelho nasce do evento, que e a origem daquele dinheiro.
        abort_if($lancamento->veioDeEvento(), 403);

        $this->livro->estornar($lancamento, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento estornado.']);

        return back();
    }

    public function destroy(Request $request, Lancamento $lancamento): RedirectResponse
    {
        $this->garantirAcesso($request, $lancamento);

        if ($lancamento->status !== Lancamento::PREVISTO || $this->livro->mesFechado($lancamento->congregacao_id, $lancamento->data_competencia->toDateString())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Só previsto de mês aberto sai. O resto se estorna.']);

            return back();
        }

        $lancamento->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento removido.']);

        return back();
    }

    public function transferir(Request $request): RedirectResponse
    {
        $contas = ContaFinanceira::query()->visiveisPara($request->user())->pluck('id');

        $dados = $request->validate([
            'origem_id' => ['required', 'integer', Rule::in($contas)],
            'destino_id' => ['required', 'integer', 'different:origem_id', Rule::in($contas)],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'data_transferencia' => ['required', 'date'],
            'descricao' => ['nullable', 'string', 'max:255'],
        ]);

        $this->livro->transferir([
            'origem_id' => (int) $dados['origem_id'],
            'destino_id' => (int) $dados['destino_id'],
            'valor' => $dados['valor'],
            'data' => (string) $dados['data_transferencia'],
            'descricao' => $dados['descricao'] ?? null,
        ], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transferência registrada.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        $congregacao = $request->integer('congregacao_id');
        $tipoPlano = $request->input('tipo') === 'entrada' ? 'receita' : 'despesa';

        return $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'conta_id' => ['required', 'integer', new PertenceAMesmaCongregacao('contas_financeiras', $congregacao)],
            'tipo' => ['required', Rule::in(['entrada', 'saida'])],
            'plano_conta_id' => [
                'required', 'integer',
                Rule::exists('plano_contas', 'id')->where(fn ($q) => $q
                    ->where('tipo', $tipoPlano)->where('aceita_lancamento', true)->where('automatica', false)->where('ativa', true)),
            ],
            'fundo_id' => ['nullable', 'integer', Rule::exists('fundos', 'id')->where('ativo', true)],
            'departamento_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('departamentos', $congregacao)],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'data_competencia' => ['required', 'date'],
            'status' => ['required', Rule::in([Lancamento::PREVISTO, Lancamento::REALIZADO])],
            'forma' => ['nullable', Rule::enum(FormaFinanceira::class)],
            'descricao' => ['required', 'string', 'max:255'],
            'documento' => ['nullable', 'string', 'max:60'],
        ]);
    }

    /** @return array<string, mixed> */
    private function opcoes(Request $request): array
    {
        $usuario = $request->user();

        return [
            'contas' => ContaFinanceira::query()->visiveisPara($usuario)->where('ativa', true)->orderBy('nome')->get(['id', 'nome', 'congregacao_id'])
                ->map(fn (ContaFinanceira $conta): array => ['value' => (string) $conta->id, 'label' => $conta->nome, 'congregacao_id' => $conta->congregacao_id])->all(),
            'planos' => PlanoConta::query()->where('aceita_lancamento', true)->where('ativa', true)->orderBy('codigo')->get()
                ->map(fn (PlanoConta $plano): array => [
                    'value' => (string) $plano->id,
                    'label' => "{$plano->codigo} {$plano->nome}",
                    'tipo' => $plano->tipo,
                    'automatica' => $plano->automatica,
                ])->all(),
            'fundos' => Fundo::query()->where('ativo', true)->orderBy('nome')->get()
                ->map(fn (Fundo $fundo): array => ['value' => (string) $fundo->id, 'label' => $fundo->nome])->all(),
            'departamentos' => Departamento::query()->visiveisPara($usuario)->orderBy('nome')->get()
                ->map(fn (Departamento $d): array => ['value' => (string) $d->id, 'label' => $d->nome])->all(),
            'formas' => FormaFinanceira::paraSelect(),
            'status' => collect(Lancamento::ROTULOS_STATUS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ];
    }

    private function garantirAcesso(Request $request, Lancamento $lancamento): void
    {
        abort_unless(Lancamento::query()->visiveisPara($request->user())->whereKey($lancamento->id)->exists(), 403);
    }
}
