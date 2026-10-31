<?php

namespace App\Http\Controllers;

use App\Enums\PublicoDoEvento;
use App\Enums\StatusInscricao;
use App\Exceptions\InscricaoRecusada;
use App\Http\Requests\IdentificacaoPublicaRequest;
use App\Http\Requests\InscricaoEventoPublicaRequest;
use App\Http\Requests\PagamentoEventoRequest;
use App\Mail\InscricaoNoEvento;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\Membro;
use App\Services\CredencialDoEvento;
use App\Services\InscreverNoEventoPublico;
use App\Services\MercadoPagoCliente;
use App\Services\PagarInscricaoDoEvento;
use App\Support\IdentidadeDoInscrito;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * O link público de um evento.
 *
 * Quem é membro se prova com CPF e data de nascimento, conferidos na própria
 * ficha. CPF inexistente e data errada têm a mesma resposta, como no
 * pré-cadastro: a tela nunca revela que um CPF é de membro a quem não acertou
 * a data.
 */
class InscricaoEventoPublicaController extends Controller
{
    public function evento(Evento $evento): Response
    {
        abort_unless($evento->inscricao_publica, 404);

        $evento->load('congregacao:id,nome');

        return Inertia::render('Publico/Evento/Show', ['evento' => $this->resumo($evento)])
            ->withViewData(['seo' => [
                'titulo' => $evento->nome,
                'descricao' => Str::limit(strip_tags((string) ($evento->descricao ?? 'Inscrições abertas na Igreja Batista da Paz.')), 150),
                'url' => route('inscricao-evento.evento', $evento->slug),
            ]]);
    }

    public function identificar(IdentificacaoPublicaRequest $request, Evento $evento): RedirectResponse
    {
        abort_unless($evento->inscricao_publica, 404);

        /** @var string $cpf */
        $cpf = $request->validated('cpf');
        /** @var string $nascimento */
        $nascimento = $request->validated('data_nascimento');

        // Consulta sempre, nos dois desfechos: pular a busca abriria um canal de tempo.
        $membro = Membro::query()->presentes()->firstWhere('cpf', $cpf);
        $conferido = $membro?->data_nascimento?->toDateString() === $nascimento;

        if (! $conferido && $evento->publico_inscricao === PublicoDoEvento::Membros) {
            return back()->withErrors([
                'cpf' => 'Este evento é só para membros, e não encontramos uma ficha com estes dados. Se você é membro, procure a secretaria.',
            ]);
        }

        IdentidadeDoInscrito::nova($cpf, $nascimento, $conferido ? $membro->getKey() : null)
            ->guardar($request, $evento);

        return redirect()->route('inscricao-evento.dados', $evento->slug);
    }

    public function dados(Request $request, Evento $evento): Response|RedirectResponse
    {
        abort_unless($evento->inscricao_publica, 404);

        $identidade = IdentidadeDoInscrito::daSessao($request, $evento);

        if ($identidade === null) {
            return redirect()->route('inscricao-evento.evento', $evento->slug);
        }

        Inertia::encryptHistory();

        $evento->load('congregacao:id,nome');
        $membro = $identidade->membroId === null ? null : Membro::query()->find($identidade->membroId);

        return Inertia::render('Publico/Evento/Dados', [
            'evento' => $this->resumo($evento),
            'primeiro_nome' => $membro === null ? null : Str::before($membro->nome, ' '),
        ]);
    }

    public function inscrever(
        InscricaoEventoPublicaRequest $request,
        Evento $evento,
        InscreverNoEventoPublico $inscrever,
    ): RedirectResponse {
        abort_unless($evento->inscricao_publica, 404);

        $identidade = IdentidadeDoInscrito::daSessao($request, $evento);

        if ($identidade === null) {
            return redirect()->route('inscricao-evento.evento', $evento->slug);
        }

        $membro = $identidade->membroId === null ? null : Membro::query()->find($identidade->membroId);

        try {
            $inscricao = $inscrever->executar(
                $evento,
                $identidade,
                $membro->nome ?? (string) $request->validated('nome'),
                $request->validated('telefone'),
                (string) $request->validated('email'),
                $request->ip(),
            );
        } catch (InscricaoRecusada $recusa) {
            return back()->withErrors(['inscricao' => $this->mensagem($recusa)]);
        }

        IdentidadeDoInscrito::esquecer($request, $evento);

        return redirect()->route('inscricao-evento.acompanhar', $inscricao->token);
    }

    public function acompanhar(string $token, MercadoPagoCliente $mercadoPago, CredencialDoEvento $credencial): Response
    {
        $inscricao = EventoInscricao::query()->where('token', $token)->firstOrFail();
        $inscricao->load(['evento.congregacao:id,nome', 'pagamento']);

        $podePagar = $inscricao->aguardandoPagamento();
        $pagamento = $inscricao->pagamento;
        $pix = $podePagar && $pagamento?->status->emAberto() === true && $pagamento->pix_copia_e_cola !== null;

        return Inertia::render('Publico/Evento/Acompanhamento', [
            'evento' => $this->resumo($inscricao->evento),
            'token' => $token,
            'inscricao' => [
                'nome' => $inscricao->nome(),
                'status' => $inscricao->status->value,
                'status_rotulo' => $inscricao->status->rotulo(),
                'status_tom' => $inscricao->status->tom(),
                'valor' => $inscricao->evento->valor_inscricao,
                'pode_pagar' => $podePagar,
                'prazo' => $podePagar ? $inscricao->pagamento_expira_em?->toIso8601String() : null,
                'pix' => $pix ? [
                    'copia_e_cola' => $pagamento->pix_copia_e_cola,
                    'qr_base64' => $pagamento->pix_qr_base64,
                ] : null,
            ],
            'credencial_qr' => $inscricao->status === StatusInscricao::Confirmada
                ? $credencial->svgDataUri($inscricao)
                : null,
            'chave_publica' => $podePagar ? $mercadoPago->chavePublica() : null,
            'ambiente_de_teste' => $podePagar && $mercadoPago->emTeste(),
        ]);
    }

    public function pagar(PagamentoEventoRequest $request, string $token, PagarInscricaoDoEvento $pagar): RedirectResponse
    {
        $inscricao = EventoInscricao::query()->where('token', $token)->firstOrFail();

        /** @var array{metodo: string, cpf: string, token?: string|null, payment_method_id?: string|null, payment_type?: string|null, email?: string|null} $dados */
        $dados = $request->validated();

        try {
            if ($dados['metodo'] === 'pix') {
                $pagar->comPix($inscricao, $dados['cpf']);
            } else {
                $pagar->comCartao($inscricao, [
                    'token' => (string) ($dados['token'] ?? ''),
                    'payment_method_id' => (string) ($dados['payment_method_id'] ?? ''),
                    'payment_type' => (string) ($dados['payment_type'] ?? ''),
                    'email' => (string) ($dados['email'] ?? ''),
                    'documento' => $dados['cpf'],
                ]);
            }
        } catch (InscricaoRecusada $recusa) {
            return back()->withErrors(['pagamento' => $recusa->getMessage()]);
        }

        return back();
    }

    /** Reenvia o link em vez de mostrá-lo: quem chegou aqui pode não ser o dono da inscrição. */
    private function mensagem(InscricaoRecusada $recusa): string
    {
        $existente = $recusa->existente;

        if ($existente === null) {
            return $recusa->getMessage();
        }

        if ($existente->email === null || $existente->token === null) {
            return 'Você já tem uma inscrição neste evento. Fale com a secretaria para receber os detalhes.';
        }

        Mail::to($existente->email)->queue(new InscricaoNoEvento($existente));

        return 'Você já tem uma inscrição neste evento. Reenviamos o link para o e-mail usado nela.';
    }

    /**
     * @return array<string, mixed>
     */
    private function resumo(Evento $evento): array
    {
        return [
            'slug' => $evento->slug,
            'nome' => $evento->nome,
            'descricao' => $evento->descricao,
            'local' => $evento->local,
            'congregacao_nome' => $evento->congregacao?->nome,
            'data_inicio' => $evento->data_inicio->format('Y-m-d'),
            'data_fim' => $evento->data_fim->format('Y-m-d'),
            'valor_inscricao' => $evento->valor_inscricao,
            'gratuito' => ! $evento->cobraInscricao(),
            'so_membros' => $evento->publico_inscricao === PublicoDoEvento::Membros,
            'abertas' => $evento->inscricoesPublicasAbertas(),
            'tem_vaga' => $evento->temVagaDisponivel(),
        ];
    }
}
