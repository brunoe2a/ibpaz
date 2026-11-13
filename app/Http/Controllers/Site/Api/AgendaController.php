<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Http\Requests\Site\AgendaRequest;
use App\Http\Resources\Site\ProgramacaoResource;
use App\Models\Programacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgendaController extends Controller
{
    public function index(AgendaRequest $request): JsonResponse
    {
        $congregacao = ResolverCongregacaoDoSite::da($request);
        $intervalo = $request->intervalo();
        $inicio = $intervalo['inicio']->toDateString();
        $fim = $intervalo['fim']->toDateString();

        $programacoes = $this->publicas($congregacao->id)
            // Programacao de varios dias entra se o intervalo dela cruza o pedido.
            ->whereDate('data_inicio', '<=', $fim)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->whereNull('data_fim')->whereDate('data_inicio', '>=', $inicio))
                ->orWhereDate('data_fim', '>=', $inicio))
            ->when($request->filled('tipo'), fn (Builder $q) => $q->where('tipo', $request->query('tipo')))
            ->when($request->filled('ministerio'), fn (Builder $q) => $q->where('departamento_id', (int) $request->query('ministerio')))
            ->orderBy('data_inicio')
            ->orderBy('hora_inicio')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $programacoes
            ->map(fn (Programacao $p): array => (new ProgramacaoResource($p, $congregacao))->resolve($request))
            ->all()]);
    }

    public function show(Request $request, int $programacao): JsonResponse
    {
        $congregacao = ResolverCongregacaoDoSite::da($request);

        // Consulta com congregacao e visibilidade, nunca route model binding:
        // interna ou de outra congregacao e 404, igual a inexistente.
        $encontrada = $this->publicas($congregacao->id)->whereKey($programacao)->firstOrFail();

        return response()->json(['data' => (new ProgramacaoResource($encontrada, $congregacao))->resolve($request)]);
    }

    /**
     * @return Builder<Programacao>
     */
    private function publicas(int $congregacaoId): Builder
    {
        return Programacao::query()
            ->where('congregacao_id', $congregacaoId)
            ->where('visibilidade', 'publica')
            ->with(['departamento:id,nome', 'evento:id,slug,inscricao_publica,status', 'setor:id,nome']);
    }
}
