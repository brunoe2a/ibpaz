<?php

namespace App\Http\Controllers;

use App\Exceptions\InscricaoRecusada;
use App\Models\Congregacao;
use App\Models\ContribuicaoConfiguracao;
use App\Models\ContribuicaoPagamento;
use App\Models\Membro;
use App\Rules\CpfValido;
use App\Services\Financeiro\DocumentosDeContribuicao;
use App\Services\Financeiro\PagarContribuicao;
use App\Services\MercadoPagoCliente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Link publico. Anonima e o caminho padrao. Quem quer se identificar prova com CPF e
 * nascimento, e a resposta e igual conferindo ou nao: a tela nunca confirma cadastro.
 * O CPF nao e gravado aqui.
 */
class ContribuicaoPublicaController extends Controller
{
    private const CHAVE_INICIO = 'contribuir.iniciado_em';

    private const SEGUNDOS_MINIMOS = 3;

    public function formulario(Request $request, MercadoPagoCliente $mercadoPago): Response
    {
        $configuracao = ContribuicaoConfiguracao::atual();
        $request->session()->put(self::CHAVE_INICIO, now()->getTimestamp());

        return Inertia::render('Publico/Contribuicao/Formulario', [
            'tipos' => $configuracao->tiposOferecidos(),
            'minimo' => (float) $configuracao->valor_minimo,
            'maximo' => (float) $configuracao->valor_maximo,
            'texto' => $configuracao->texto,
            'aceita_cartao' => $configuracao->cartao_publico && $mercadoPago->chavePublica() !== '',
        ])->withViewData(['seo' => [
            'titulo' => 'Contribua com a IBPaz',
            'descricao' => 'Dízimo e oferta por Pix ou cartão.',
            'url' => route('contribuicao.formulario'),
        ]]);
    }

    public function iniciar(Request $request): RedirectResponse
    {
        // Robo ve resposta de sucesso e nao aprende o que o barrou.
        if ($request->filled('site') || ! $this->preencheuComCalma($request)) {
            return redirect()->route('contribuicao.formulario');
        }

        $configuracao = ContribuicaoConfiguracao::atual();

        $dados = $request->validate([
            'tipo_id' => ['required', 'integer', Rule::in(array_column($configuracao->tiposOferecidos(), 'value'))],
            'valor' => ['required', 'numeric', "min:{$configuracao->valor_minimo}", "max:{$configuracao->valor_maximo}"],
            'metodo' => ['required', Rule::in($configuracao->cartao_publico ? ['pix', 'cartao'] : ['pix'])],
            'nome' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'cpf' => ['nullable', 'string', 'digits:11', new CpfValido],
            'data_nascimento' => ['nullable', 'date', 'required_with:cpf'],
            'consentimento' => ['boolean'],
        ]);

        $informou = filled($dados['nome'] ?? null) || filled($dados['email'] ?? null) || filled($dados['cpf'] ?? null);

        if ($informou) {
            $request->validate(['consentimento' => ['accepted']]);
        }

        $membro = $this->conferir($dados['cpf'] ?? null, $dados['data_nascimento'] ?? null);

        $pagamento = ContribuicaoPagamento::create([
            'congregacao_id' => $membro->congregacao_id ?? Congregacao::sede()?->id,
            'membro_id' => $membro?->id,
            'tipo_id' => $dados['tipo_id'],
            'valor' => $dados['valor'],
            'metodo' => $dados['metodo'],
            'canal' => 'publico',
            'nome_informado' => $dados['nome'] ?? null,
            'email' => $dados['email'] ?? null,
            'consentimento_em' => $informou ? now() : null,
            'consentimento_ip' => $informou ? $request->ip() : null,
        ]);

        return redirect()->route('contribuicao.acompanhar', $pagamento->token);
    }

    public function acompanhar(string $token, MercadoPagoCliente $mercadoPago): Response
    {
        $pagamento = $this->doToken($token);
        $pagamento->load('tipo:id,nome');

        return Inertia::render('Publico/Contribuicao/Acompanhamento', [
            'token' => $token,
            'pagamento' => [
                'status' => $pagamento->status,
                'status_rotulo' => ContribuicaoPagamento::ROTULOS_STATUS[$pagamento->status],
                'tipo' => $pagamento->tipo?->nome,
                'valor' => $pagamento->valor,
                'metodo' => $pagamento->metodo,
                'pode_pagar' => $pagamento->status === ContribuicaoPagamento::AGUARDANDO
                    && ($pagamento->metodo === 'pix' || $pagamento->ordem_criada_em === null),
                'tem_recibo' => $pagamento->contribuicao_id !== null,
                'pix' => $pagamento->pix_copia_e_cola === null ? null : [
                    'copia_e_cola' => $pagamento->pix_copia_e_cola,
                    'qr_base64' => $pagamento->pix_qr_base64,
                ],
            ],
            'chave_publica' => $mercadoPago->chavePublica() ?: null,
            'ambiente_de_teste' => $mercadoPago->emTeste(),
            'pix_pede_cpf' => (bool) config('services.mercadopago.pix_exige_cpf'),
        ]);
    }

    public function pagar(Request $request, string $token, PagarContribuicao $pagar): RedirectResponse
    {
        $pagamento = $this->doToken($token);

        if ($pagamento->metodo === 'cartao' && $pagamento->canal === 'publico' && ! ContribuicaoConfiguracao::atual()->cartao_publico) {
            return back()->withErrors(['pagamento' => 'O cartão está indisponível agora. Contribua com Pix.']);
        }

        $cartao = $pagamento->metodo === 'cartao';

        $dados = $request->validate([
            'cpf' => [$cartao || config('services.mercadopago.pix_exige_cpf') ? 'required' : 'nullable', 'string', 'digits:11', new CpfValido],
            'token' => [$cartao ? 'required' : 'nullable', 'string', 'max:255'],
            'payment_method_id' => [$cartao ? 'required' : 'nullable', 'string', 'max:40'],
            'payment_type' => [$cartao ? 'required' : 'nullable', Rule::in(['credit_card', 'debit_card'])],
            'email' => [$cartao ? 'required' : 'nullable', 'email:rfc', 'max:255'],
        ]);

        try {
            if ($cartao) {
                $pagar->comCartao($pagamento, [
                    'token' => (string) $dados['token'],
                    'payment_method_id' => (string) $dados['payment_method_id'],
                    'payment_type' => (string) $dados['payment_type'],
                    'email' => (string) $dados['email'],
                    'documento' => (string) $dados['cpf'],
                ]);
            } else {
                $pagar->comPix($pagamento, (string) ($dados['cpf'] ?? ''));
            }
        } catch (InscricaoRecusada $recusa) {
            return back()->withErrors(['pagamento' => $recusa->getMessage()]);
        }

        return back();
    }

    public function recibo(string $token, DocumentosDeContribuicao $documentos): HttpResponse
    {
        $pagamento = $this->doToken($token);
        $contribuicao = $pagamento->contribuicao;
        abort_if($contribuicao === null || $contribuicao->estornada_em !== null, 404);

        return $documentos->recibo($contribuicao, $pagamento->nome_informado)->download("recibo-{$contribuicao->id}.pdf");
    }

    private function doToken(string $token): ContribuicaoPagamento
    {
        return ContribuicaoPagamento::query()->where('token', $token)->firstOrFail();
    }

    private function preencheuComCalma(Request $request): bool
    {
        $inicio = (int) $request->session()->get(self::CHAVE_INICIO, 0);

        return $inicio > 0 && now()->getTimestamp() - $inicio >= self::SEGUNDOS_MINIMOS;
    }

    /** Consulta sempre que veio CPF, nos dois desfechos, para nao abrir canal de tempo. */
    private function conferir(?string $cpf, ?string $nascimento): ?Membro
    {
        if (blank($cpf)) {
            return null;
        }

        $membro = Membro::query()->presentes()->firstWhere('cpf', $cpf);

        return $membro?->data_nascimento?->toDateString() === date('Y-m-d', (int) strtotime((string) $nascimento)) ? $membro : null;
    }
}
