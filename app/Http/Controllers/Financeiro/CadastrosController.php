<?php

namespace App\Http\Controllers\Financeiro;

use App\Enums\FormaFinanceira;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\ContribuicaoTipo;
use App\Models\Fechamento;
use App\Models\FinanceiroConfiguracao;
use App\Models\Fundo;
use App\Models\PlanoConta;
use App\Rules\CongregacaoPermitida;
use App\Services\Financeiro\LivroCaixa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Contas, plano de contas, fundos e a configuracao do financeiro. */
class CadastrosController extends Controller
{
    public function __construct(private readonly LivroCaixa $livro) {}

    public function contas(Request $request): Response
    {
        $usuario = $request->user();
        $configuracao = FinanceiroConfiguracao::atual();

        return inertia('Financeiro/Contas', [
            'contas' => ContaFinanceira::query()->visiveisPara($usuario)->with('congregacao:id,nome')->orderBy('nome')->get()
                ->map(fn (ContaFinanceira $conta): array => [
                    ...$conta->only(['id', 'congregacao_id', 'nome', 'tipo', 'banco', 'agencia', 'numero', 'codigo_contabil', 'saldo_inicial', 'ativa']),
                    'data_saldo_inicial' => $conta->data_saldo_inicial->toDateString(),
                    'congregacao_nome' => $conta->congregacao?->nome,
                    'saldo' => $this->livro->saldoDaConta($conta),
                ])->all(),
            'tipos' => collect(ContaFinanceira::TIPOS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'formas' => FormaFinanceira::paraSelect(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
            'configuracao' => [
                'data_inicio' => $configuracao?->data_inicio->toDateString(),
                'alcada_aprovacao' => $configuracao->alcada_aprovacao ?? '1000.00',
                'contas_padrao' => $configuracao->contas_padrao ?? [],
            ],
            'pode_configurar' => $usuario->veTodasCongregacoes(),
        ]);
    }

    public function guardarConta(Request $request): RedirectResponse
    {
        ContaFinanceira::create($this->validarConta($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta criada.']);

        return back();
    }

    public function atualizarConta(Request $request, ContaFinanceira $conta): RedirectResponse
    {
        abort_unless(ContaFinanceira::query()->visiveisPara($request->user())->whereKey($conta->id)->exists(), 403);

        $dados = $this->validarConta($request);

        // Mudar o saldo inicial mexeria em mes que ja foi fechado com outro numero.
        if (Fechamento::query()->fechados()->where('congregacao_id', $conta->congregacao_id)->exists()) {
            unset($dados['saldo_inicial'], $dados['data_saldo_inicial']);
        }

        $conta->update([...$dados, 'congregacao_id' => $conta->congregacao_id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta atualizada.']);

        return back();
    }

    public function configurar(Request $request): RedirectResponse
    {
        abort_unless($request->user()->veTodasCongregacoes(), 403);

        $dados = $request->validate([
            'data_inicio' => ['required', 'date'],
            'alcada_aprovacao' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'contas_padrao' => ['nullable', 'array'],
            'contas_padrao.*' => ['array'],
            'contas_padrao.*.*' => ['nullable', 'integer', 'exists:contas_financeiras,id'],
        ]);

        $configuracao = FinanceiroConfiguracao::atual() ?? new FinanceiroConfiguracao;

        if ($configuracao->exists && Fechamento::query()->fechados()->exists()) {
            unset($dados['data_inicio']);
        }

        $configuracao->fill($dados)->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuração salva.']);

        return back();
    }

    public function plano(): Response
    {
        return inertia('Financeiro/PlanoDeContas', [
            'planos' => PlanoConta::query()->orderBy('codigo')->get()->all(),
        ]);
    }

    public function guardarPlano(Request $request): RedirectResponse
    {
        $dados = $request->validate($this->regrasDoPlano());
        /** @var PlanoConta $pai */
        $pai = PlanoConta::query()->findOrFail($dados['pai_id']);

        PlanoConta::create([...$dados, 'tipo' => $pai->tipo]);
        $pai->update(['aceita_lancamento' => false]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta do plano criada.']);

        return back();
    }

    public function atualizarPlano(Request $request, PlanoConta $plano): RedirectResponse
    {
        $plano->update($request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'codigo_contabil' => ['nullable', 'string', 'max:30'],
            'ativa' => ['required', 'boolean'],
            'imobilizado' => ['required', 'boolean'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta do plano atualizada.']);

        return back();
    }

    public function removerPlano(PlanoConta $plano): RedirectResponse
    {
        $emUso = $plano->lancamentos()->withTrashed()->exists()
            || $plano->filhas()->exists()
            || ContribuicaoTipo::query()->where('plano_conta_id', $plano->id)->exists();

        if ($emUso) {
            $plano->update(['ativa' => false]);
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Esta conta tem movimento: foi inativada.']);

            return back();
        }

        $plano->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta do plano removida.']);

        return back();
    }

    public function fundos(Request $request): Response
    {
        $veTudo = $request->user()->veTodasCongregacoes();

        return inertia('Financeiro/Fundos', [
            'fundos' => Fundo::query()->orderBy('nome')->get()
                ->map(fn (Fundo $fundo): array => [
                    ...$fundo->only(['id', 'nome', 'descricao', 'saldo_inicial', 'ativo']),
                    'saldo' => $veTudo ? $this->livro->saldoDoFundo($fundo) : null,
                ])->all(),
            'pode_editar' => $veTudo,
        ]);
    }

    public function guardarFundo(Request $request): RedirectResponse
    {
        abort_unless($request->user()->veTodasCongregacoes(), 403);

        Fundo::create($this->validarFundo($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fundo criado.']);

        return back();
    }

    public function atualizarFundo(Request $request, Fundo $fundo): RedirectResponse
    {
        abort_unless($request->user()->veTodasCongregacoes(), 403);

        $fundo->update($this->validarFundo($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fundo atualizado.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validarConta(Request $request): array
    {
        return $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::in(array_keys(ContaFinanceira::TIPOS))],
            'banco' => ['nullable', 'string', 'max:255'],
            'agencia' => ['nullable', 'string', 'max:20'],
            'numero' => ['nullable', 'string', 'max:30'],
            'codigo_contabil' => ['nullable', 'string', 'max:30'],
            'saldo_inicial' => ['required', 'numeric', 'between:-9999999999.99,9999999999.99'],
            'data_saldo_inicial' => ['required', 'date'],
            'ativa' => ['required', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function regrasDoPlano(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20', 'unique:plano_contas,codigo'],
            'nome' => ['required', 'string', 'max:255'],
            'pai_id' => ['required', 'integer', 'exists:plano_contas,id'],
            'codigo_contabil' => ['nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, mixed> */
    private function validarFundo(Request $request): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:255'],
            'saldo_inicial' => ['required', 'numeric', 'between:-9999999999.99,9999999999.99'],
            'ativo' => ['required', 'boolean'],
        ]);
    }
}
