<?php

namespace App\Http\Controllers;

use App\Models\Contribuicao;
use App\Models\ContribuicaoConfiguracao;
use App\Models\ContribuicaoPagamento;
use App\Models\Membro;
use App\Services\Financeiro\DocumentosDeContribuicao;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Tudo parte da ficha de quem esta logado. Nenhuma rota recebe id de pessoa. */
class PortalContribuicaoController extends Controller
{
    public function iniciar(Request $request): Response
    {
        $configuracao = ContribuicaoConfiguracao::atual();
        $membro = $this->fichaDe($request);

        $dados = $request->validate([
            'tipo_id' => ['required', 'integer', Rule::in(array_column($configuracao->tiposOferecidos(), 'value'))],
            'valor' => ['required', 'numeric', "min:{$configuracao->valor_minimo}", "max:{$configuracao->valor_maximo}"],
            'metodo' => ['required', Rule::in(['pix', 'cartao'])],
        ]);

        $pagamento = ContribuicaoPagamento::create([
            ...$dados,
            'congregacao_id' => $membro->congregacao_id,
            'membro_id' => $membro->id,
            'canal' => 'portal',
            'nome_informado' => $membro->nome,
            'email' => $request->user()->email,
        ]);

        // Recarga inteira: a CSP do Mercado Pago so vale se a pagina nascer na rota dele.
        return Inertia::location(route('contribuicao.acompanhar', $pagamento->token));
    }

    public function lembrete(Request $request): RedirectResponse
    {
        $dados = $request->validate(['ligado' => ['required', 'boolean']]);

        $this->fichaDe($request)->forceFill(['lembrete_contribuicao' => $dados['ligado']])->save();

        return back();
    }

    public function recibo(Request $request, Contribuicao $contribuicao, DocumentosDeContribuicao $documentos): HttpResponse
    {
        abort_if($contribuicao->membro_id !== $this->fichaDe($request)->id || $contribuicao->estornada_em !== null, 404);

        return $documentos->recibo($contribuicao)->download("recibo-{$contribuicao->id}.pdf");
    }

    public function informe(Request $request, int $ano, DocumentosDeContribuicao $documentos): HttpResponse
    {
        return $documentos->informe($this->fichaDe($request), $ano)->download("informe-{$ano}.pdf");
    }

    private function fichaDe(Request $request): Membro
    {
        /** @var Membro $membro */
        $membro = $request->user()->membro;

        return $membro;
    }
}
