<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppConexao;
use App\Services\WhatsApp\ProcessarEventoWhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Autentica pelo sha256 do cabecalho, em tempo constante. Instancia inexistente responde
 * 401 como token errado, contra um hash ficticio, para nao revelar quais nomes existem.
 * Depois de autenticado responde sempre 200, porque a Evolution reentrega em outro status.
 */
class WebhookWhatsAppController extends Controller
{
    public function __invoke(Request $request, string $instancia, ProcessarEventoWhatsApp $processar): JsonResponse
    {
        $conexao = WhatsAppConexao::query()->where('instancia', $instancia)->first();

        // Sem hash nada autentica. O ficticio e aleatorio: um texto fixo viraria senha publica.
        $esperado = $conexao->webhook_token_hash ?? hash('sha256', Str::random(40));
        $recebido = $request->header('X-Webhook-Token');
        $valido = is_string($recebido) && $recebido !== '' && hash_equals($esperado, hash('sha256', $recebido));

        abort_if($conexao === null || ! $valido, 401);

        $processar->executar($conexao, $request->all());

        return response()->json(['ok' => true]);
    }
}
