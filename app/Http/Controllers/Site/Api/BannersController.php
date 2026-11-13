<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverCongregacaoDoSite;
use App\Http\Resources\Site\BannerResource;
use App\Models\SiteBanner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BannersController extends Controller
{
    /** So o que esta no ar hoje (ativo e dentro da janela de datas). */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $banners = SiteBanner::query()
            ->where('congregacao_id', ResolverCongregacaoDoSite::da($request)->id)
            ->noAr()
            ->orderBy('ordem')
            ->orderBy('id')
            ->get();

        return BannerResource::collection($banners);
    }
}
