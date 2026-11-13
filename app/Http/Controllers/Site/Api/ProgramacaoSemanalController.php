<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Models\ProgramacaoSerie;
use App\Services\Site\GradeSemanal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramacaoSemanalController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $congregacao = ResolverCongregacaoDoSite::da($request);
        // O app roda em UTC: entre 20h e 24h em Cuiaba o dia de UTC ja virou.
        $hoje = now('America/Cuiaba');

        // Serie publica e com ao menos uma ocorrencia publica nos proximos 60 dias: a
        // serie interna nunca vaza, e a que teve as proximas datas fechadas uma a uma
        // tambem sai da grade.
        $series = ProgramacaoSerie::query()
            ->where('congregacao_id', $congregacao->id)
            ->where('ativa', true)
            ->where('visibilidade', 'publica')
            ->whereHas('ocorrencias', fn ($q) => $q
                ->where('visibilidade', 'publica')
                ->whereBetween('data_inicio', [$hoje->toDateString(), $hoje->copy()->addDays(60)->toDateString()]))
            ->with('departamento:id,nome')
            ->get();

        $atualizado = $series->max('updated_at');

        return response()->json(['data' => [
            ...GradeSemanal::montar($series),
            'atualizado_em' => $atualizado?->copy()->setTimezone('America/Cuiaba')->toIso8601String(),
        ]]);
    }
}
