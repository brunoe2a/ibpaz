<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Services\Financeiro\RelatorioFinanceiro;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Response;

class PainelController extends Controller
{
    public function __construct(private readonly RelatorioFinanceiro $relatorio) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $congregacao = $this->congregacaoDaTela($request);
        $hoje = now('America/Cuiaba');
        $saldos = $this->relatorio->saldosPorConta($congregacao);

        return inertia('Financeiro/Index', [
            'filtros' => ['congregacao_id' => (string) ($congregacao ?? '')],
            'mes' => $this->relatorio->resultado($congregacao, $hoje->copy()->startOfMonth()->toDateString(), $hoje->copy()->endOfMonth()->toDateString()),
            'saldo_total' => array_sum(array_column($saldos, 'saldo')),
            'contas' => $saldos,
            // Fundo e da igreja toda: o saldo dele nao cabe na visao de uma congregacao.
            'fundos' => $usuario->veTodasCongregacoes() ? $this->relatorio->saldosPorFundo() : [],
            'grafico' => $this->relatorio->dozeMeses($congregacao),
            'contribuicoes' => $this->relatorio->contribuicoesPorTipo($congregacao),
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
        ]);
    }

    public function balancete(Request $request): HttpResponse
    {
        $dados = $request->validate(['competencia' => ['required', 'date_format:Y-m']]);
        $congregacao = $this->congregacaoDaTela($request) ?? Congregacao::sede()?->id;
        abort_if($congregacao === null, 404);

        $mes = CarbonImmutable::createFromFormat('Y-m-d', "{$dados['competencia']}-01");

        return Pdf::loadView('pdf.balancete', [
            'balancete' => $this->relatorio->balancete($congregacao, $mes),
            'mes' => $mes,
            'congregacao' => Congregacao::query()->find($congregacao),
            'contas' => $this->relatorio->saldosPorConta($congregacao),
        ])->setPaper('a4')->download("balancete-{$dados['competencia']}.pdf");
    }

    private function congregacaoDaTela(Request $request): ?int
    {
        $usuario = $request->user();

        return $usuario->veTodasCongregacoes()
            ? ($request->filled('congregacao_id') ? $request->integer('congregacao_id') : null)
            : $usuario->congregacao_id;
    }
}
