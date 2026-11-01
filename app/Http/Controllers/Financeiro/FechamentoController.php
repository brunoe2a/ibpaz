<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\ExtratoLinha;
use App\Models\Fechamento;
use App\Models\FinanceiroConfiguracao;
use App\Rules\CongregacaoPermitida;
use App\Services\Financeiro\FechamentoMensal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FechamentoController extends Controller
{
    public function __construct(private readonly FechamentoMensal $fechamentos) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $congregacao = $usuario->veTodasCongregacoes()
            ? ($request->integer('congregacao_id') ?: Congregacao::sede()?->id)
            : $usuario->congregacao_id;

        $inicio = FinanceiroConfiguracao::atual()?->data_inicio;
        $linhas = Fechamento::query()->where('congregacao_id', $congregacao)->get()
            ->keyBy(fn (Fechamento $fechamento): string => $fechamento->competencia->format('Y-m'));
        $pendentes = ExtratoLinha::query()
            ->where('status', ExtratoLinha::PENDENTE)
            ->whereIn('conta_id', ContaFinanceira::query()->where('congregacao_id', $congregacao)->select('id'))
            ->get(['data'])
            ->countBy(fn (ExtratoLinha $linha): string => $linha->data->format('Y-m'));
        $meses = [];

        if ($inicio !== null) {
            $mes = CarbonImmutable::parse($inicio->toDateString())->startOfMonth();
            $atual = now('America/Cuiaba')->format('Y-m');

            for (; $mes->format('Y-m') < $atual; $mes = $mes->addMonth()) {
                $linha = $linhas[$mes->format('Y-m')] ?? null;
                array_unshift($meses, [
                    'competencia' => $mes->format('Y-m'),
                    'rotulo' => $mes->format('m/Y'),
                    'id' => $linha?->id,
                    'fechado' => $linha?->fechado_em !== null,
                    'linhas_pendentes' => $pendentes[$mes->format('Y-m')] ?? 0,
                    'fechado_em' => $linha?->fechado_em?->toIso8601String(),
                    'motivo_reabertura' => $linha?->motivo_reabertura,
                ]);
            }
        }

        return inertia('Financeiro/Fechamento', [
            'meses' => $meses,
            'congregacao_id' => $congregacao,
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
            'tem_inicio' => $inicio !== null,
        ]);
    }

    public function fechar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'competencia' => ['required', 'date_format:Y-m'],
        ]);

        $this->fechamentos->fechar($dados['congregacao_id'], "{$dados['competencia']}-01", $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mês fechado.']);

        return back();
    }

    public function reabrir(Request $request, Fechamento $fechamento): RedirectResponse
    {
        $usuario = $request->user();
        abort_if(! $usuario->veTodasCongregacoes() && $fechamento->congregacao_id !== $usuario->congregacao_id, 403);

        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']]);

        $this->fechamentos->reabrir($fechamento, $dados['motivo'], $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mês reaberto.']);

        return back();
    }
}
