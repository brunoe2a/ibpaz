<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Http\Resources\Site\MinisterioResource;
use App\Models\Departamento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MinisteriosController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $departamentos = Departamento::query()
            ->where('congregacao_id', ResolverCongregacaoDoSite::da($request)->id)
            ->where('ativo', true)
            ->where('exibir_no_site', true)
            ->with('lideres.membro:id,nome')
            ->orderBy('site_ordem')
            ->orderBy('nome')
            ->get();

        return MinisterioResource::collection($departamentos);
    }
}
