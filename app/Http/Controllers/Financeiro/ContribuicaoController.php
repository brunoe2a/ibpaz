<?php

namespace App\Http\Controllers\Financeiro;

use App\Enums\FormaFinanceira;
use App\Enums\StatusMembro;
use App\Exports\ContribuicoesExport;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\Contribuicao;
use App\Models\ContribuicaoTipo;
use App\Models\Membro;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Financeiro\LivroCaixa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContribuicaoController extends Controller
{
    public function __construct(private readonly LivroCaixa $livro) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $filtros = $this->filtros($request);

        if ($filtros['membro_id'] !== '') {
            $membro = Membro::query()->visiveisPara($usuario)->findOrFail($filtros['membro_id']);
            $this->registrarConsulta($membro, 'Consultou as contribuições da pessoa');
        }

        $consulta = $this->consulta($request, $filtros);
        $centavos = (int) (clone $consulta)->selectRaw('COALESCE(SUM(ROUND(valor * 100)), 0) AS c')->value('c');

        return inertia('Financeiro/Contribuicoes', [
            'contribuicoes' => $consulta->with(['tipo:id,nome', 'membro:id,nome', 'visitante:id,nome'])
                ->orderByDesc('data')
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Contribuicao $c): array => [
                    'id' => $c->id,
                    'data' => $c->data->toDateString(),
                    'pessoa' => $c->pessoaNome() ?? 'Anônima',
                    'membro_id' => $c->membro_id,
                    'tipo' => $c->tipo?->nome,
                    'forma' => FormaFinanceira::from($c->forma)->rotulo(),
                    'origem' => $c->origem,
                    'valor' => $c->valor,
                    'pode_estornar' => $c->origem === 'manual',
                ]),
            'filtros' => $filtros,
            'total' => $centavos / 100,
            'tipos' => ContribuicaoTipo::query()->where('ativo', true)->orderBy('id')->get()
                ->map(fn (ContribuicaoTipo $t): array => ['value' => (string) $t->id, 'label' => $t->nome])->all(),
            'formas' => FormaFinanceira::paraSelect(),
            'membros' => Membro::query()->visiveisPara($usuario)->where('status', StatusMembro::Ativo)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all(),
            'contas' => ContaFinanceira::query()->visiveisPara($usuario)->where('ativa', true)->orderBy('nome')->get(['id', 'nome', 'congregacao_id'])
                ->map(fn (ContaFinanceira $conta): array => ['value' => (string) $conta->id, 'label' => $conta->nome, 'congregacao_id' => $conta->congregacao_id])->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $congregacao = $request->integer('congregacao_id');

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'conta_id' => ['required', 'integer', new PertenceAMesmaCongregacao('contas_financeiras', $congregacao)],
            'membro_id' => ['nullable', 'integer', new PertenceAMesmaCongregacao('membros', $congregacao)],
            'tipo_id' => ['required', 'integer', Rule::exists('contribuicao_tipos', 'id')->where('ativo', true)],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'data_contribuicao' => ['required', 'date'],
            'forma' => ['required', Rule::enum(FormaFinanceira::class)],
        ]);

        $dados['data'] = $dados['data_contribuicao'];

        DB::transaction(function () use ($dados, $request): void {
            /** @var ContribuicaoTipo $tipo */
            $tipo = ContribuicaoTipo::query()->findOrFail($dados['tipo_id']);

            $contribuicao = Contribuicao::create([
                ...array_diff_key($dados, ['conta_id' => true, 'data_contribuicao' => true]),
                'origem' => 'manual',
                'registrado_por' => $request->user()->id,
            ]);

            // A descricao nao leva o nome: o livro e lido por quem nao ve contribuicao.
            $lancamento = $this->livro->registrar([
                'congregacao_id' => $dados['congregacao_id'],
                'conta_id' => $dados['conta_id'],
                'plano_conta_id' => $tipo->plano_conta_id,
                'fundo_id' => $tipo->fundo_id,
                'tipo' => 'entrada',
                'valor' => $dados['valor'],
                'data_competencia' => $dados['data'],
                'forma' => $dados['forma'],
                'descricao' => $tipo->nome,
                'origem_type' => $contribuicao->getMorphClass(),
                'origem_id' => $contribuicao->id,
            ], $request->user());

            $contribuicao->update(['lancamento_id' => $lancamento->id]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contribuição registrada.']);

        return back();
    }

    public function estornar(Request $request, Contribuicao $contribuicao): RedirectResponse
    {
        $this->garantirAcesso($request, $contribuicao);
        // A do culto divide o lancamento com as outras: estorna-se a linha do livro.
        abort_if($contribuicao->origem !== 'manual' || $contribuicao->lancamento === null, 404);

        $this->livro->estornar($contribuicao->lancamento, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contribuição estornada.']);

        return back();
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        activity('contribuicoes')->causedBy($request->user())->log('Exportou contribuições para Excel');

        return Excel::download(
            new ContribuicoesExport($this->consulta($request, $this->filtros($request))),
            'contribuicoes-ibpaz.xlsx',
        );
    }

    public function recibo(Request $request, Contribuicao $contribuicao): HttpResponse
    {
        $this->garantirAcesso($request, $contribuicao);
        abort_if($contribuicao->estornada_em !== null, 404);

        if ($contribuicao->membro !== null) {
            $this->registrarConsulta($contribuicao->membro, 'Emitiu recibo de contribuição');
        }

        return Pdf::loadView('pdf.recibo-contribuicao', ['contribuicao' => $contribuicao->load(['tipo', 'congregacao'])])
            ->setPaper('a5')
            ->download("recibo-{$contribuicao->id}.pdf");
    }

    public function informe(Request $request, Membro $membro): HttpResponse
    {
        abort_unless(Membro::query()->visiveisPara($request->user())->whereKey($membro->id)->exists(), 403);

        $ano = $request->integer('ano') ?: (int) now('America/Cuiaba')->format('Y') - 1;
        $this->registrarConsulta($membro, "Emitiu informe anual de {$ano}");

        $contribuicoes = Contribuicao::query()->validas()->where('membro_id', $membro->id)
            ->whereYear('data', $ano)
            ->with('tipo:id,nome')
            ->orderBy('data')
            ->get();

        return Pdf::loadView('pdf.informe-contribuicoes', [
            'membro' => $membro->load('congregacao:id,nome'),
            'ano' => $ano,
            'contribuicoes' => $contribuicoes,
            'total' => $contribuicoes->sum(fn (Contribuicao $c): int => (int) round((float) $c->valor * 100)) / 100,
        ])->setPaper('a4')->download("informe-{$ano}-{$membro->id}.pdf");
    }

    /** @return array{inicio: string, fim: string, tipo_id: string, membro_id: string} */
    private function filtros(Request $request): array
    {
        $hoje = now('America/Cuiaba');

        return [
            'inicio' => (string) $request->query('inicio', $hoje->copy()->startOfMonth()->toDateString()),
            'fim' => (string) $request->query('fim', $hoje->copy()->endOfMonth()->toDateString()),
            'tipo_id' => (string) $request->query('tipo_id', ''),
            'membro_id' => (string) $request->query('membro_id', ''),
        ];
    }

    /**
     * @param  array{inicio: string, fim: string, tipo_id: string, membro_id: string}  $filtros
     * @return Builder<Contribuicao>
     */
    private function consulta(Request $request, array $filtros): Builder
    {
        return Contribuicao::query()
            ->visiveisPara($request->user())
            ->validas()
            ->whereBetween('data', [$filtros['inicio'], $filtros['fim']])
            ->when($filtros['tipo_id'] !== '', fn (Builder $q) => $q->where('tipo_id', $filtros['tipo_id']))
            ->when($filtros['membro_id'] !== '', fn (Builder $q) => $q->where('membro_id', $filtros['membro_id']));
    }

    private function registrarConsulta(Membro $membro, string $descricao): void
    {
        activity('contribuicoes')->performedOn($membro)->log($descricao);
    }

    private function garantirAcesso(Request $request, Contribuicao $contribuicao): void
    {
        abort_unless(Contribuicao::query()->visiveisPara($request->user())->whereKey($contribuicao->id)->exists(), 403);
    }
}
