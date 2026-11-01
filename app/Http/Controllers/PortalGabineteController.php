<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Gabinete\SecretariaGabineteController;
use App\Models\GabineteAgendamento;
use App\Models\Membro;
use App\Services\Gabinete\AgendaDoGabinete;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Sem texto livre: o conteudo pertence a conversa. Anotacao nao passa por aqui. */
class PortalGabineteController extends Controller
{
    public function __construct(private readonly AgendaDoGabinete $agenda) {}

    public function vagas(Request $request): JsonResponse
    {
        $dados = $request->validate(['pastor_id' => ['required', 'integer'], 'data' => ['required', 'date']]);

        return response()->json($this->agenda->vagas(SecretariaGabineteController::pastor((int) $dados['pastor_id']), $dados['data']));
    }

    public function solicitar(Request $request): RedirectResponse
    {
        $membro = $this->fichaDe($request);

        $dados = $request->validate([
            'pastor_id' => ['required', 'integer'],
            'inicio_em' => ['required', 'date'],
            'fim_em' => ['required', 'date', 'after:inicio_em'],
            'categoria' => ['required', Rule::in(array_keys(GabineteAgendamento::CATEGORIAS))],
        ]);

        $this->agenda->marcar(SecretariaGabineteController::pastor((int) $dados['pastor_id']), [
            'congregacao_id' => $membro->congregacao_id,
            'membro_id' => $membro->id,
            'inicio_em' => $dados['inicio_em'],
            'fim_em' => $dados['fim_em'],
            'categoria' => $dados['categoria'],
            'status' => 'solicitado',
        ], $request->user(), soEmVaga: true);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pedido enviado.']);

        return back();
    }

    public function responder(Request $request, GabineteAgendamento $agendamento): RedirectResponse
    {
        abort_if($agendamento->membro_id !== $this->fichaDe($request)->id, 404);

        // Quem confirma e o pastor: o membro so pode desistir.
        $request->validate(['status' => ['required', Rule::in(['cancelado'])]]);
        $this->agenda->mudarStatus($agendamento, 'cancelado');

        return back();
    }

    private function fichaDe(Request $request): Membro
    {
        /** @var Membro $membro */
        $membro = $request->user()->membro;

        return $membro;
    }
}
