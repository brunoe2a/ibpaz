<?php

namespace App\Http\Controllers;

use App\Exceptions\FalhaNoGateway;
use App\Services\ConciliarOrdemDoMercadoPago;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Aviso do Mercado Pago de que uma ordem mudou.
 *
 * Segredo vazio na configuração é recusa, nunca aceite. A assinatura barra
 * tráfego de fora, mas o status vem sempre da API, então nem um aviso forjado
 * confirmaria inscrição. Qualquer resposta que não seja 200 ou 201 faz o
 * Mercado Pago reenviar, e é isso que se quer quando a consulta à API falha.
 */
class WebhookMercadoPagoController extends Controller
{
    public function __invoke(Request $request, ConciliarOrdemDoMercadoPago $conciliar): JsonResponse
    {
        // O PHP troca o ponto de `data.id` por sublinhado na query string.
        $ordemId = (string) ($request->query('data_id') ?? $request->input('data.id') ?? '');

        if (! $this->assinaturaValida($request, $ordemId)) {
            Log::warning('Webhook do Mercado Pago com assinatura inválida.', ['ip' => $request->ip()]);

            return response()->json(['error' => 'invalid signature'], 401);
        }

        if ($request->input('type') !== 'order' || $ordemId === '') {
            return response()->json(['ignored' => true]);
        }

        try {
            $conciliar->executar($ordemId);
        } catch (FalhaNoGateway $erro) {
            report($erro);

            return response()->json(['error' => 'retry'], 503);
        }

        return response()->json(['received' => true]);
    }

    /**
     * O manifesto usa o id em minúsculas, mesmo o id da ordem vindo em maiúsculas.
     */
    private function assinaturaValida(Request $request, string $ordemId): bool
    {
        $segredo = trim((string) config('services.mercadopago.webhook_secret'));

        if ($segredo === '') {
            return false;
        }

        $partes = [];

        foreach (explode(',', (string) $request->header('x-signature')) as $parte) {
            [$chave, $valor] = array_pad(explode('=', trim($parte), 2), 2, '');
            $partes[$chave] = $valor;
        }

        if (($partes['ts'] ?? '') === '' || ($partes['v1'] ?? '') === '') {
            return false;
        }

        $manifesto = ($ordemId === '' ? '' : 'id:'.strtolower($ordemId).';')
            .($request->hasHeader('x-request-id') ? 'request-id:'.$request->header('x-request-id').';' : '')
            .'ts:'.$partes['ts'].';';

        return hash_equals(hash_hmac('sha256', $manifesto, $segredo), $partes['v1']);
    }
}
