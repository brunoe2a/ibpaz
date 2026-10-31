<?php

namespace App\Services;

use App\Enums\StatusPagamento;
use App\Exceptions\FalhaNoGateway;
use App\Exceptions\InscricaoRecusada;
use App\Models\EventoInscricao;
use App\Models\EventoPagamento;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Pagamento feito na tela do IBPaz, com Pix ou cartão.
 *
 * Cada tentativa é uma ordem própria, com seu registro em `evento_pagamentos`.
 * Recusa de cartão não derruba a inscrição: a vaga segue reservada até o fim do
 * prazo e a pessoa tenta de novo. Só existe uma tentativa em aberto por vez, para
 * ninguém pagar duas vezes a mesma inscrição.
 */
class PagarInscricaoDoEvento
{
    public function __construct(
        private readonly MercadoPagoCliente $mercadoPago,
        private readonly ConciliarOrdemDoMercadoPago $conciliar,
    ) {}

    public function comPix(EventoInscricao $inscricao, string $cpf): void
    {
        $aberto = $this->pagamentoEmAberto($inscricao);

        if ($aberto?->metodo === 'pix' && $aberto->pix_copia_e_cola !== null) {
            return;
        }

        $this->fecharTentativa($aberto);
        $pagamento = $this->novaTentativa($inscricao, 'pix');

        $ordem = $this->criarOrdem($pagamento, $inscricao, $cpf, [
            'payment_method' => ['id' => 'pix', 'type' => 'bank_transfer'],
            'expiration_time' => 'PT'.$this->horasRestantes($inscricao).'H',
        ]);

        $copiaECola = data_get($ordem, 'transactions.payments.0.payment_method.qr_code');
        $qr = data_get($ordem, 'transactions.payments.0.payment_method.qr_code_base64');

        if (! is_string($copiaECola) || ! is_string($qr)) {
            $this->desistir($pagamento);

            throw new InscricaoRecusada('Não conseguimos gerar o Pix agora. Tente de novo em alguns minutos.');
        }

        $pagamento->update(['pix_copia_e_cola' => $copiaECola, 'pix_qr_base64' => $qr]);
    }

    /**
     * @param  array{token: string, payment_method_id: string, payment_type: string, email: string, documento: string}  $cartao
     */
    public function comCartao(EventoInscricao $inscricao, array $cartao): void
    {
        $this->fecharTentativa($this->pagamentoEmAberto($inscricao));
        $pagamento = $this->novaTentativa($inscricao, 'cartao');

        $ordem = $this->criarOrdem($pagamento, $inscricao, $cartao['documento'], [
            'payment_method' => [
                'id' => $cartao['payment_method_id'],
                'type' => $cartao['payment_type'],
                'token' => $cartao['token'],
                'installments' => 1,
            ],
        ], $cartao['email']);

        if (($ordem['status'] ?? null) === 'failed' || isset($ordem['errors'])) {
            $this->desistir($pagamento);

            throw new InscricaoRecusada('O cartão foi recusado. Confira os dados ou tente outra forma de pagamento.');
        }
    }

    /**
     * @param  array<string, mixed>  $transacao
     * @return array<string, mixed>
     */
    private function criarOrdem(
        EventoPagamento $pagamento,
        EventoInscricao $inscricao,
        string $cpf,
        array $transacao,
        ?string $email = null,
    ): array {
        try {
            $ordem = $this->mercadoPago->criarOrdem(
                $pagamento,
                $transacao,
                $inscricao->nome(),
                $email ?? (string) $inscricao->email,
                $cpf,
            );
        } catch (FalhaNoGateway $erro) {
            report($erro);
            $this->desistir($pagamento);

            throw new InscricaoRecusada('Não conseguimos falar com o Mercado Pago agora. Tente de novo em alguns minutos.');
        }

        $ordemId = (string) ($ordem['id'] ?? '');

        if ($ordemId !== '') {
            $pagamento->update(['gateway_id' => $ordemId]);
            $this->conciliar->aplicar($ordem, $ordemId);
        }

        return $ordem;
    }

    private function pagamentoEmAberto(EventoInscricao $inscricao): ?EventoPagamento
    {
        return $inscricao->pagamentos()
            ->where('status', StatusPagamento::Aguardando->value)
            ->latest('id')
            ->first();
    }

    /**
     * Cancelar antes de abrir outra é o que impede pagamento em dobro. Se o
     * Mercado Pago não aceitar, a ordem pode já estar paga: melhor recusar a nova.
     */
    private function fecharTentativa(?EventoPagamento $aberto): void
    {
        if ($aberto === null) {
            return;
        }

        if ($aberto->gateway_id === null) {
            throw new InscricaoRecusada('Já há um pagamento em andamento. Aguarde um instante.');
        }

        try {
            $this->mercadoPago->cancelarOrdem($aberto->gateway_id);
        } catch (FalhaNoGateway $erro) {
            report($erro);

            throw new InscricaoRecusada('Não foi possível trocar a forma de pagamento agora. Se você já pagou, aguarde a confirmação.');
        }

        $aberto->update(['status' => StatusPagamento::Cancelado]);
    }

    private function novaTentativa(EventoInscricao $inscricao, string $metodo): EventoPagamento
    {
        return DB::transaction(function () use ($inscricao, $metodo): EventoPagamento {
            $bloqueada = EventoInscricao::query()->lockForUpdate()->findOrFail($inscricao->id);

            if (! $bloqueada->aguardandoPagamento()) {
                throw new InscricaoRecusada('Esta inscrição não está mais aguardando pagamento.');
            }

            if ($this->pagamentoEmAberto($bloqueada) !== null) {
                throw new InscricaoRecusada('Já há um pagamento em andamento. Aguarde um instante.');
            }

            return $bloqueada->pagamentos()->create([
                'metodo' => $metodo,
                'status' => StatusPagamento::Aguardando,
                'valor' => $bloqueada->evento->valor_inscricao,
            ]);
        });
    }

    private function desistir(EventoPagamento $pagamento): void
    {
        $pagamento->refresh();

        if ($pagamento->status->emAberto()) {
            $pagamento->update(['status' => StatusPagamento::Cancelado]);
        }
    }

    private function horasRestantes(EventoInscricao $inscricao): int
    {
        /** @var CarbonInterface $prazo */
        $prazo = $inscricao->pagamento_expira_em;

        return max(1, (int) ceil(now()->diffInHours($prazo)));
    }
}
