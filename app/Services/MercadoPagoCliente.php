<?php

namespace App\Services;

use App\Exceptions\FalhaNoGateway;
use App\Models\EventoPagamento;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Transporte para a API de Orders do Mercado Pago.
 *
 * Checkout Transparente: o cartão vira token no navegador, pelo SDK do Mercado
 * Pago, e só o token chega aqui. Cada operação que mexe em dinheiro leva uma
 * chave de idempotência fixa, para que repetição não duplique nada.
 */
class MercadoPagoCliente
{
    private const BASE = 'https://api.mercadopago.com';

    public function configurado(): bool
    {
        return $this->accessToken() !== '' && $this->chavePublica() !== '';
    }

    public function emTeste(): bool
    {
        return config('services.mercadopago.ambiente') !== 'producao';
    }

    private function accessToken(): string
    {
        return trim((string) config('services.mercadopago.access_token'));
    }

    public function chavePublica(): string
    {
        return trim((string) config('services.mercadopago.public_key'));
    }

    /**
     * Modo automático: o pagamento é processado já na criação da ordem. Recusa
     * de cartão volta como 402 com a ordem criada, e isso é resposta de negócio,
     * não falha de transporte: o chamador lê `status` e `errors`.
     *
     * @param  array<string, mixed>  $transacao
     * @return array<string, mixed>
     */
    public function criarOrdem(
        EventoPagamento $pagamento,
        array $transacao,
        string $nome,
        string $email,
        string $cpf,
    ): array {
        $valor = number_format((float) $pagamento->valor, 2, '.', '');
        [$primeiroNome, $sobrenome] = array_pad(explode(' ', trim($nome), 2), 2, '');

        return $this->resultado(fn (): Response => $this->http('ibpaz-cobranca-'.$pagamento->id)->post('/v1/orders', [
            'type' => 'online',
            'processing_mode' => 'automatic',
            'external_reference' => $pagamento->referenciaExterna(),
            'total_amount' => $valor,
            'payer' => array_filter([
                'email' => $email,
                'first_name' => $primeiroNome,
                'last_name' => $sobrenome,
                'identification' => ['type' => 'CPF', 'number' => $cpf],
            ], fn (mixed $campo): bool => $campo !== ''),
            'transactions' => ['payments' => [['amount' => $valor, ...$transacao]]],
        ]), aceitaRecusa: true);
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
        // Só o Access Token: a chave pública é do campo de cartão, e o Pix funciona sem ela.
        if ($this->accessToken() === '') {
            $prefixo = $this->emTeste() ? 'TESTE' : 'PRODUCAO';

            throw new FalhaNoGateway("MERCADOPAGO_{$prefixo}_ACCESS_TOKEN não configurado.");
        }

        $requisicao = Http::baseUrl(self::BASE)
            ->withToken($this->accessToken())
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
    private function resultado(callable $chamada, bool $aceitaRecusa = false): array
    {
        try {
            $resposta = $chamada();
        } catch (ConnectionException $erro) {
            throw new FalhaNoGateway('Mercado Pago fora do ar: '.$erro->getMessage(), previous: $erro);
        }

        if ($aceitaRecusa && $resposta->status() === 402) {
            return (array) $resposta->json();
        }

        if ($resposta->failed()) {
            $codigo = $resposta->json('errors.0.code') ?? $resposta->json('code') ?? $resposta->json('error');

            throw new FalhaNoGateway(trim('Mercado Pago recusou a chamada: HTTP '.$resposta->status().' '.(is_string($codigo) ? $codigo : '')));
        }

        return (array) $resposta->json();
    }
}
