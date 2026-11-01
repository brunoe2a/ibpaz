<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\ContribuicaoConfiguracao;
use App\Models\ContribuicaoPagamento;
use App\Services\Financeiro\ConciliarContribuicao;
use App\Support\QrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class ContribuicaoOnlineController extends Controller
{
    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $status = (string) $request->query('status', '');
        $configuracao = ContribuicaoConfiguracao::atual();

        return inertia('Financeiro/ContribuicoesOnline', [
            'pagamentos' => ContribuicaoPagamento::query()
                ->when(! $usuario->veTodasCongregacoes(), fn ($q) => $q->where('congregacao_id', $usuario->congregacao_id))
                ->when($status === 'conferir', fn ($q) => $q->where('conferir', true))
                ->when($status !== '' && $status !== 'conferir', fn ($q) => $q->where('status', $status))
                ->with(['tipo:id,nome', 'membro:id,nome'])
                ->latest('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (ContribuicaoPagamento $p): array => [
                    'id' => $p->id,
                    'data' => $p->created_at?->toIso8601String(),
                    'pessoa' => $p->membro->nome ?? $p->nome_informado ?? 'Anônima',
                    'tipo' => $p->tipo?->nome,
                    'metodo' => $p->metodo,
                    'valor' => $p->valor,
                    'status' => $p->status,
                    'status_rotulo' => ContribuicaoPagamento::ROTULOS_STATUS[$p->status],
                    'conferir' => $p->conferir,
                    'pode_lancar' => $p->conferir && $p->status === ContribuicaoPagamento::APROVADO && $p->contribuicao_id === null,
                ]),
            'filtros' => ['status' => $status],
            'configuracao' => [
                'valor_minimo' => $configuracao->valor_minimo,
                'valor_maximo' => $configuracao->valor_maximo,
                'texto' => $configuracao->texto,
                'cartao_publico' => $configuracao->cartao_publico,
                'recusas_por_hora' => $configuracao->recusas_por_hora,
            ],
            'link' => route('contribuicao.formulario'),
            'qr' => QrCode::svgDataUri(route('contribuicao.formulario')),
        ]);
    }

    public function configurar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'valor_minimo' => ['required', 'numeric', 'min:1'],
            'valor_maximo' => ['required', 'numeric', 'gt:valor_minimo', 'max:999999'],
            'texto' => ['nullable', 'string', 'max:1000'],
            'cartao_publico' => ['required', 'boolean'],
            'recusas_por_hora' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $configuracao = ContribuicaoConfiguracao::atual();
        $configuracao->fill($dados)->save();

        activity('contribuicoes')->performedOn($configuracao)->log('Alterou a configuração da contribuição online');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuração salva.']);

        return back();
    }

    /** Uma pessoa decide: vale como contribuicao, ou so sai da fila. */
    public function resolver(Request $request, ContribuicaoPagamento $pagamento, ConciliarContribuicao $conciliar): RedirectResponse
    {
        $usuario = $request->user();
        abort_if(! $usuario->veTodasCongregacoes() && $pagamento->congregacao_id !== $usuario->congregacao_id, 403);

        $dados = $request->validate(['acao' => ['required', 'in:lancar,dispensar']]);

        if ($dados['acao'] === 'lancar' && ! $conciliar->lancarConferido($pagamento)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Não foi possível lançar. Confira a conta do Mercado Pago em Contas.']);

            return back();
        }

        $pagamento->update(['conferir' => false]);
        activity('contribuicoes')->performedOn($pagamento)->withProperties(['acao' => $dados['acao']])->log('Resolveu pagamento online');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pagamento resolvido.']);

        return back();
    }

    public function qr(): HttpResponse
    {
        return response(QrCode::png(route('contribuicao.formulario'), 900), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="contribuir-ibpaz.png"',
        ]);
    }

    public function cartaz(): HttpResponse
    {
        $url = route('contribuicao.formulario');

        return Pdf::loadView('pdf.cartaz-contribuicao', [
            'url' => $url,
            'qr' => 'data:image/png;base64,'.base64_encode(QrCode::png($url, 700)),
        ])->setPaper('a4')->stream('cartaz-contribuicao.pdf');
    }
}
