<?php

namespace App\Http\Controllers\Financeiro;

use App\Enums\FormaFinanceira;
use App\Enums\StatusChamado;
use App\Http\Controllers\Controller;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\ContaPagar;
use App\Models\ContaPagarAnexo;
use App\Models\Departamento;
use App\Models\Fornecedor;
use App\Models\Fundo;
use App\Models\PlanoConta;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Financeiro\ContasAPagar;
use App\Services\GuardarAnexo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContaPagarController extends Controller
{
    /** Plano-base: chamado de manutencao cai em Manutencao. */
    private const PLANO_MANUTENCAO = '2.04';

    public function __construct(
        private readonly ContasAPagar $contas,
        private readonly GuardarAnexo $anexos,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $hoje = now('America/Cuiaba');
        $filtros = [
            'status' => (string) $request->query('status', ''),
            'fornecedor_id' => (string) $request->query('fornecedor_id', ''),
            'busca' => (string) $request->query('busca', ''),
        ];

        $base = fn (): Builder => ContaPagar::query()->visiveisPara($usuario);

        return inertia('Financeiro/ContasPagar', [
            'contas' => $base()
                ->with(['fornecedor:id,nome', 'plano:id,codigo,nome', 'anexos:id,conta_pagar_id,nome_original'])
                ->when($filtros['status'] !== '', fn (Builder $q) => $q->where('status', $filtros['status']))
                ->when($filtros['fornecedor_id'] !== '', fn (Builder $q) => $q->where('fornecedor_id', $filtros['fornecedor_id']))
                ->when($filtros['busca'] !== '', fn (Builder $q) => $q->where('descricao', 'like', '%'.addcslashes($filtros['busca'], '\\%_').'%'))
                ->orderBy('vencimento')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (ContaPagar $conta): array => [
                    'id' => $conta->id,
                    'descricao' => $conta->descricao,
                    'fornecedor_nome' => $conta->fornecedor?->nome,
                    'plano_nome' => $conta->plano?->nome,
                    'valor' => $conta->valor,
                    'vencimento' => $conta->vencimento->toDateString(),
                    'status' => $conta->status,
                    'status_rotulo' => ContaPagar::ROTULOS_STATUS[$conta->status],
                    'congregacao_id' => $conta->congregacao_id,
                    'atrasada' => in_array($conta->status, [ContaPagar::ABERTA, ContaPagar::APROVADA], true)
                        && $conta->vencimento->toDateString() < $hoje->toDateString(),
                    'recorrente' => $conta->serie_id !== null,
                    'pode_aprovar' => $conta->status === ContaPagar::ABERTA && $conta->criado_por !== $usuario->id,
                    'anexos' => $conta->anexos->map(fn (ContaPagarAnexo $anexo): array => $anexo->only(['id', 'nome_original']))->all(),
                ]),
            'filtros' => $filtros,
            'estatisticas' => [
                'em_aberto' => (float) $base()->emAberto()->sum('valor'),
                'atrasadas' => $base()->emAberto()->whereDate('vencimento', '<', $hoje->toDateString())->count(),
                'proximos_7_dias' => $base()->emAberto()->whereBetween('vencimento', [$hoje->toDateString(), $hoje->copy()->addDays(7)->toDateString()])->count(),
                'aguardando_aprovacao' => $base()->where('status', ContaPagar::ABERTA)->count(),
            ],
            'opcoes' => $this->opcoes($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $congregacao = $request->integer('congregacao_id');

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'fornecedor_id' => ['nullable', 'integer', 'exists:fornecedores,id'],
            'descricao' => ['required', 'string', 'max:240'],
            'plano_conta_id' => ['required', 'integer', $this->planoDeDespesa()],
            'fundo_id' => ['nullable', 'integer', 'exists:fundos,id'],
            'departamento_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('departamentos', $congregacao)],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'vencimento' => ['required', 'date'],
            'competencia' => ['nullable', 'date'],
        ]);

        $extras = $request->validate([
            'parcelas' => ['nullable', 'integer', 'min:1', 'max:60'],
            'recorrente' => ['boolean'],
        ]);

        $this->contas->criar($dados, $extras['parcelas'] ?? 1, $extras['recorrente'] ?? false, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta cadastrada.']);

        return back();
    }

    /** O custo pode ja ter sido pago por outro caminho, entao so por pedido de alguem. */
    public function doChamado(Request $request, ChamadoManutencao $chamado): RedirectResponse
    {
        $usuario = $request->user();
        abort_if(! $usuario->veTodasCongregacoes() && $chamado->congregacao_id !== $usuario->congregacao_id, 403);
        abort_if($chamado->status !== StatusChamado::Concluido || (float) $chamado->custo <= 0, 422);

        $existente = ContaPagar::query()
            ->where('origem_type', $chamado->getMorphClass())
            ->where('origem_id', $chamado->id)
            ->where('status', '!=', ContaPagar::CANCELADA)
            ->exists();

        if ($existente) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Este chamado já tem conta a pagar.']);

            return back();
        }

        $hoje = now('America/Cuiaba')->toDateString();

        $this->contas->criar([
            'congregacao_id' => $chamado->congregacao_id,
            'descricao' => mb_substr("Manutenção: {$chamado->titulo} ({$chamado->setor?->nome})", 0, 240),
            'plano_conta_id' => PlanoConta::query()->where('codigo', self::PLANO_MANUTENCAO)->value('id'),
            'valor' => $chamado->custo,
            'vencimento' => $hoje,
            'competencia' => $hoje,
            'origem_type' => $chamado->getMorphClass(),
            'origem_id' => $chamado->id,
        ], 1, false, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta a pagar gerada.']);

        return redirect()->route('financeiro.contas-pagar.index');
    }

    public function aprovar(Request $request, ContaPagar $conta): RedirectResponse
    {
        $this->garantirAcesso($request, $conta);

        $this->contas->aprovar($conta, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta aprovada.']);

        return back();
    }

    public function baixar(Request $request, ContaPagar $conta): RedirectResponse
    {
        $this->garantirAcesso($request, $conta);

        $dados = $request->validate([
            'conta_id' => ['required', 'integer', new PertenceAMesmaCongregacao('contas_financeiras', $conta->congregacao_id)],
            'data_pagamento' => ['required', 'date'],
            'forma' => ['nullable', Rule::enum(FormaFinanceira::class)],
        ]);

        $this->contas->baixar($conta, $dados, $request->user(), $request->boolean('confirmar_fundo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta paga.']);

        return back();
    }

    public function cancelar(Request $request, ContaPagar $conta): RedirectResponse
    {
        $this->garantirAcesso($request, $conta);

        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']]);

        $this->contas->cancelar($conta, $dados['motivo']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta cancelada.']);

        return back();
    }

    public function anexar(Request $request, ContaPagar $conta): RedirectResponse
    {
        $this->garantirAcesso($request, $conta);

        $request->validate(['arquivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240']]);

        $arquivo = $request->file('arquivo');
        $caminho = $this->anexos->guardar($arquivo, 'contas-pagar');

        if ($caminho === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Não foi possível guardar o arquivo.']);

            return back();
        }

        $conta->anexos()->create([
            'caminho' => $caminho,
            'nome_original' => mb_substr($arquivo->getClientOriginalName(), 0, 255),
            'enviado_por' => $request->user()->id,
        ]);

        return back();
    }

    public function baixarAnexo(Request $request, ContaPagar $conta, ContaPagarAnexo $anexo): StreamedResponse
    {
        $this->garantirAcesso($request, $conta);
        abort_if($anexo->conta_pagar_id !== $conta->id, 404);

        return Storage::download($anexo->caminho, $anexo->nome_original);
    }

    public function fornecedores(): Response
    {
        return inertia('Financeiro/Fornecedores', [
            'fornecedores' => Fornecedor::query()->orderBy('nome')->get()->all(),
        ]);
    }

    public function guardarFornecedor(Request $request): RedirectResponse
    {
        Fornecedor::create($this->validarFornecedor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fornecedor cadastrado.']);

        return back();
    }

    public function atualizarFornecedor(Request $request, Fornecedor $fornecedor): RedirectResponse
    {
        $fornecedor->update($this->validarFornecedor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fornecedor atualizado.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validarFornecedor(Request $request): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'documento' => ['nullable', 'string', 'max:20'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'chave_pix' => ['nullable', 'string', 'max:255'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['required', 'boolean'],
        ]);
    }

    private function planoDeDespesa(): mixed
    {
        return Rule::exists('plano_contas', 'id')->where(fn ($q) => $q
            ->where('tipo', 'despesa')->where('aceita_lancamento', true)->where('automatica', false)->where('ativa', true));
    }

    /** @return array<string, mixed> */
    private function opcoes(Request $request): array
    {
        $usuario = $request->user();

        return [
            'fornecedores' => Fornecedor::query()->where('ativo', true)->orderBy('nome')->get()
                ->map(fn (Fornecedor $f): array => ['value' => (string) $f->id, 'label' => $f->nome])->all(),
            'planos' => PlanoConta::query()->where('tipo', 'despesa')->where('aceita_lancamento', true)->where('automatica', false)->where('ativa', true)->orderBy('codigo')->get()
                ->map(fn (PlanoConta $p): array => ['value' => (string) $p->id, 'label' => "{$p->codigo} {$p->nome}"])->all(),
            'fundos' => Fundo::query()->where('ativo', true)->orderBy('nome')->get()
                ->map(fn (Fundo $f): array => ['value' => (string) $f->id, 'label' => $f->nome])->all(),
            'departamentos' => Departamento::query()->visiveisPara($usuario)->orderBy('nome')->get()
                ->map(fn (Departamento $d): array => ['value' => (string) $d->id, 'label' => $d->nome])->all(),
            'contas' => ContaFinanceira::query()->visiveisPara($usuario)->where('ativa', true)->orderBy('nome')->get()
                ->map(fn (ContaFinanceira $c): array => ['value' => (string) $c->id, 'label' => $c->nome, 'congregacao_id' => $c->congregacao_id])->all(),
            'formas' => FormaFinanceira::paraSelect(),
            'status' => collect(ContaPagar::ROTULOS_STATUS)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ];
    }

    private function garantirAcesso(Request $request, ContaPagar $conta): void
    {
        abort_unless(ContaPagar::query()->visiveisPara($request->user())->whereKey($conta->id)->exists(), 403);
    }
}
