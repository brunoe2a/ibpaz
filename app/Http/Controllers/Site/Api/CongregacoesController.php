<?php

namespace App\Http\Controllers\Site\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Site\CongregacaoResource;
use App\Models\Congregacao;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CongregacoesController extends Controller
{
    /** Congregacoes ativas, sede primeiro, para o seletor do site. */
    public function index(): AnonymousResourceCollection
    {
        $congregacoes = Congregacao::query()
            ->ativas()
            ->orderByRaw("tipo = 'sede' desc")
            ->orderBy('nome')
            ->get();

        return CongregacaoResource::collection($congregacoes);
    }
}
