<?php

namespace App\Http\Controllers;

use App\Services\BuscaDePessoas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PessoaController extends Controller
{
    public function buscar(Request $request, BuscaDePessoas $busca): JsonResponse
    {
        return response()->json($busca->buscar($request->user(), (string) $request->query('termo', '')));
    }
}
