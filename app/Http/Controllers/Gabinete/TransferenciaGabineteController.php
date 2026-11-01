<?php

namespace App\Http\Controllers\Gabinete;

use App\Http\Controllers\Controller;
use App\Models\GabineteAcompanhamento;
use App\Models\GabineteAgendamento;
use App\Models\GabineteAtendimento;
use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** O administrador escolhe o destino por contagem, sem ler uma linha do conteudo. */
class TransferenciaGabineteController extends Controller
{
    public function index(Request $request): Response
    {
        $this->garantirAdministrador($request);

        $autores = GabineteAtendimento::query()->pluck('autor_id')
            ->merge(GabineteAcompanhamento::query()->pluck('autor_id'))->unique();

        return inertia('Gabinete/Transferencia', [
            'origens' => array_values(User::query()->whereIn('id', $autores)->where('ativo', false)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u): array => [
                    'value' => (string) $u->id,
                    'label' => $u->name,
                    'registros' => GabineteAtendimento::query()->where('autor_id', $u->id)->count() + GabineteAcompanhamento::query()->where('autor_id', $u->id)->count(),
                ])->all()),
            'destinos' => SecretariaGabineteController::pastores(),
        ]);
    }

    public function transferir(Request $request): RedirectResponse
    {
        $this->garantirAdministrador($request);

        $dados = $request->validate(['origem_id' => ['required', 'integer'], 'destino_id' => ['required', 'integer', 'different:origem_id']]);

        $origem = User::query()->where('ativo', false)->whereKey($dados['origem_id'])->firstOrFail();
        $destino = SecretariaGabineteController::pastor((int) $dados['destino_id']);

        DB::transaction(function () use ($origem, $destino): void {
            $atendimentos = GabineteAtendimento::query()->where('autor_id', $origem->id)->update(['autor_id' => $destino->id]);
            $acompanhamentos = GabineteAcompanhamento::query()->where('autor_id', $origem->id)->update(['autor_id' => $destino->id]);
            GabineteAgendamento::query()->where('pastor_id', $origem->id)->vivos()->update(['pastor_id' => $destino->id]);

            activity('gabinete')
                ->performedOn($destino)
                ->withProperties(['origem_id' => $origem->id, 'atendimentos' => $atendimentos, 'acompanhamentos' => $acompanhamentos])
                ->log('Transferiu registros do gabinete');
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registros transferidos.']);

        return back();
    }

    private function garantirAdministrador(Request $request): void
    {
        abort_unless($request->user()->hasRole(Permissoes::PAPEL_ADMINISTRADOR), 403);
    }
}
