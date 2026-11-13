<?php

namespace App\Http\Controllers\Site\Api;

use App\Enums\StatusMembro;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Http\Resources\Site\PequenoGrupoResource;
use App\Models\PequenoGrupo;
use App\Models\SiteConfiguracao;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PequenosGruposController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $congregacao = ResolverCongregacaoDoSite::da($request);
        // O app roda em UTC: entre 20h e 24h em Cuiaba o dia de UTC ja virou.
        $hoje = now('America/Cuiaba')->toDateString();

        $grupos = PequenoGrupo::query()
            ->where('congregacao_id', $congregacao->id)
            ->where('status', 'ativo')
            ->whereNull('encerrado_em')
            ->with(['lideres' => fn (Relation $q) => $q
                ->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>', $hoje))
                ->where(fn ($q) => $q->whereNull('inicio')->orWhere('inicio', '<=', $hoje))
                // So quem ainda e membro (nao excluido, nao desligado/anonimizado/falecido/transferido).
                ->whereHas('membro', fn ($q) => $q->whereIn('status', StatusMembro::presentes()))
                ->with('membro:id,nome')])
            ->orderBy('dia_semana')
            ->orderBy('horario')
            ->orderBy('nome')
            ->get();

        $config = SiteConfiguracao::query()->where('congregacao_id', $congregacao->id)->first();

        return response()->json(['data' => [
            'coordenacao' => [
                'nome' => $config?->pg_coordenacao_nome,
                'whatsapp' => $config?->pg_coordenacao_whatsapp,
                'texto' => $config?->pg_texto,
            ],
            'grupos' => PequenoGrupoResource::collection($grupos)->resolve($request),
        ]]);
    }
}
