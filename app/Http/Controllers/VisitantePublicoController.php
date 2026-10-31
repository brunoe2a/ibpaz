<?php

namespace App\Http\Controllers;

use App\Enums\CategoriaVisitante;
use App\Enums\OrigemVisitante;
use App\Enums\SituacaoVisitante;
use App\Http\Requests\VisitantePublicoRequest;
use App\Models\Congregacao;
use App\Models\Visitante;
use App\Services\AcompanharVisitante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Response;

/**
 * Formulario do QR Code na recepcao e no telao.
 *
 * A resposta e a mesma exista ou nao o celular, e robo que preenche o campo escondido
 * tambem recebe o obrigado. Quem envia nunca descobre se alguem ja esta cadastrado.
 */
class VisitantePublicoController extends Controller
{
    public function formulario(): Response
    {
        return inertia('Publico/Visitante/Formulario', [
            'congregacoes' => Congregacao::query()
                ->where('ativa', true)
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn (Congregacao $c): array => ['value' => (string) $c->id, 'label' => $c->nome])
                ->all(),
            'congregacao_padrao' => (string) (Congregacao::sede()->id ?? ''),
        ]);
    }

    public function enviar(VisitantePublicoRequest $request, AcompanharVisitante $acompanhar): RedirectResponse
    {
        if (blank($request->validated('site'))) {
            $this->registrar($request, $acompanhar);
        }

        return redirect()->route('visitante.obrigado');
    }

    public function obrigado(): Response
    {
        return inertia('Publico/Visitante/Obrigado');
    }

    private function registrar(VisitantePublicoRequest $request, AcompanharVisitante $acompanhar): void
    {
        $dados = $request->validated();
        $hoje = now('America/Cuiaba')->toDateString();

        DB::transaction(function () use ($request, $dados, $hoje, $acompanhar): void {
            $existente = ($dados['celular'] ?? null) === null ? null : Visitante::query()
                ->where('congregacao_id', $dados['congregacao_id'])
                ->where('celular', $dados['celular'])
                ->whereNull('anonimizado_em')
                ->first();

            if ($existente !== null) {
                // Celular conhecido soma a visita e nao altera nada: quem digitou pode
                // nao ser o dono do numero.
                $acompanhar->registrarVisita($existente, $hoje, 'Formulário público', null);

                if (mb_strtolower(trim($dados['nome'])) !== mb_strtolower($existente->nome)) {
                    $acompanhar->anotarDivergencia($existente, "O link público recebeu este celular com o nome {$dados['nome']}. Confira o cadastro.");
                }

                return;
            }

            $visitante = Visitante::create([
                'congregacao_id' => $dados['congregacao_id'],
                'nome' => $dados['nome'],
                'celular' => $dados['celular'] ?? null,
                'email' => $dados['email'] ?? null,
                'bairro' => $dados['bairro'] ?? null,
                'como_conheceu' => $dados['como_conheceu'] ?? null,
                'aceita_contato' => (bool) ($dados['aceita_contato'] ?? false),
                'categoria' => CategoriaVisitante::Visitante,
                'situacao' => SituacaoVisitante::Novo,
                'origem' => OrigemVisitante::LinkPublico,
                'consentimento_em' => now(),
                'consentimento_ip' => $request->ip(),
            ]);

            $acompanhar->registrarVisita($visitante, $hoje, 'Formulário público', null);
        });
    }
}
