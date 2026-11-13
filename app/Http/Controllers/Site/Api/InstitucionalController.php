<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Http\Resources\Site\InstitucionalResource;
use Illuminate\Http\Request;

class InstitucionalController extends Controller
{
    public function __invoke(Request $request): InstitucionalResource
    {
        $congregacao = ResolverCongregacaoDoSite::da($request)->load('siteConfiguracao');

        return new InstitucionalResource($congregacao);
    }
}
