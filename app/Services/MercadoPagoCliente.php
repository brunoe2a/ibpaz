<?php

namespace App\Services;

use App\Exceptions\FalhaNoGateway;
use App\Models\EventoPagamento;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Transporte para a API de Orders do Mercado Pago (Checkout Pro).
 *
 * A pessoa paga na página do próprio Mercado Pago: cartão e CPF não passam pelo
 * IBPaz. Cada operação que mexe em dinheiro leva uma chave de idempotência fixa
 * por cobrança, para que clique duplo ou repetição não duplique nada.
 */
class MercadoPagoCliente
{
    private const BASE = 'https://api.mercadopago.com';

    public function configurado(): bool
    {
        return trim((string) config('services.mercadopago.access_token')) !== '';
    }

    /**
     * @return array{id: string, url_pagamento: string}
     */
    public function criarOrdem(
        EventoPagamento $pagamento,
        string $descricao,
        string $nome,
        string $email,
        int $horasDeValidade,
        string $urlDeRetorno,
    ): array {
        $valor = number_format((float) $pagamento->valor, 2, '.', '');
        [$primeiroNome, $sobrenome] = array_pad(explode(' ', trim($nome), 2), 2, '');

        $online = [
            'success_url' => $urlDeRetorno,
            'failure_url' => $urlDeRetorno,
            'pending_url' => $urlDeRetorno,
        ];

        // O retorno automático só faz sentido com o site em HTTPS público.
        if (str_starts_with($urlDeRetorno, 'https://')) {
            $online['auto_return'] = 'approved';
        }

        $ordem = $this->resultado(fn (): Response => $this->http('ibpaz-cobranca-'.$pagamento->id)->post('/v1/orders', [
            'type' => 'online',
            'processing_mode' => 'manual',
            'external_reference' => $pagamento->referenciaExterna(),
            'total_amount' => $valor,
            'description' => $descricao,
            'expiration_time' => 'PT'.$horasDeValidade.'H',
            'payer' => array_filter([
                'email' => $email,
                'first_name' => $primeiroNome,
                'last_name' => $sobrenome,
            ], fn (string $valor): bool => $valor !== ''),
            'items' => [[
                'title' => $descricao,
                'quantity' => 1,
                'unit_price' => $valor,
            ]],
            'config' => [
                'statement_descriptor' => 'IBPAZ',
                'online' => $online,
            ],
        ]));

        if (! isset($ordem['id'], $ordem['checkout_url'])) {
            throw new FalhaNoGateway('Mercado Pago não devolveu a ordem completa.');
        }

        return ['id' => (string) $ordem['id'], 'url_pagamento' => (string) $ordem['checkout_url']];
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarOrdem(string $ordemId): array
    {
        return $this->resultado(fn (): Response => $this->http()->get('/v1/orders/'.rawurlencode($ordemId)));
    }

    public function cancelarOrdem(string $ordemId): void
    {
        $this->resultado(fn (): Response => $this->http('ibpaz-cancela-'.$ordemId)
            ->withBody('', 'application/json')
            ->post('/v1/orders/'.rawurlencode($ordemId).'/cancel'));
    }

    /** Corpo vazio é estorno total. */
    public function estornarOrdem(string $ordemId): void
    {
        $this->resultado(fn (): Response => $this->http('ibpaz-estorno-'.$ordemId)
            ->withBody('', 'application/json')
            ->post('/v1/orders/'.rawurlencode($ordemId).'/refund'));
    }

    private function http(?string $chaveDeIdempotencia = null): PendingRequest
    {
        if (! $this->configurado()) {
            throw new FalhaNoGateway('MERCADOPAGO_ACCESS_TOKEN não configurado.');
        }

        $requisicao = Http::baseUrl(self::BASE)
            ->withToken((string) config('services.mercadopago.access_token'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15);

        return $chaveDeIdempotencia === null
            ? $requisicao
            : $requisicao->withHeaders(['X-Idempotency-Key' => $chaveDeIdempotencia]);
    }

    /**
     * @param  callable(): Response  $chamada
     * @return array<string, mixed>
     */
    private function resultado(callable $chamada): array
    {
        try {
            $resposta = $chamada();
        } catch (ConnectionException $erro) {
            throw new FalhaNoGateway('Mercado Pago fora do ar: '.$erro->getMessage(), previous: $erro);
        }

        if ($resposta->failed()) {
            throw new FalhaNoGateway('Mercado Pago recusou a chamada: HTTP '.$resposta->status());
        }

        return (array) $resposta->json();
    }
}
