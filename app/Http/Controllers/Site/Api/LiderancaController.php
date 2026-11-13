<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Http\Resources\Site\LiderResource;
use App\Models\SiteLider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LiderancaController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $lideres = SiteLider::query()
            ->where('congregacao_id', ResolverCongregacaoDoSite::da($request)->id)
            ->where('ativo', true)
            ->orderBy('ordem')
            ->orderBy('id')
            ->get();

        return LiderResource::collection($lideres);
    }
}
