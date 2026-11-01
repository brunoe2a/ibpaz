<?php

namespace App\Services;

use App\Enums\StatusInscricao;
use App\Enums\StatusPagamento;
use App\Mail\InscricaoNoEvento;
use App\Models\ContribuicaoPagamento;
use App\Models\EventoInscricao;
use App\Models\EventoPagamento;
use App\Services\Financeiro\ConciliarContribuicao;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Traz o estado da ordem no Mercado Pago para a cobrança e a inscrição.
 *
 * Decide sempre pelo que a API responde agora, nunca pelo conteúdo do webhook,
 * que só traz o id. Por isso o aviso pode chegar repetido ou fora de ordem: o
 * `lockForUpdate()` faz o segundo esperar e ler o status gravado pelo primeiro.
 */
class ConciliarOrdemDoMercadoPago
{
    public function __construct(
        private readonly MercadoPagoCliente $mercadoPago,
        private readonly FinanceiroDoEvento $financeiro,
        private readonly ConciliarContribuicao $contribuicoes,
    ) {}

    public function executar(string $ordemId): void
    {
        $this->aplicar($this->mercadoPago->consultarOrdem($ordemId), $ordemId);
    }

    /**
     * @param  array<string, mixed>  $ordem  resposta da API, nunca o corpo do webhook
     */
    public function aplicar(array $ordem, string $ordemId): void
    {
        $referencia = (string) ($ordem['external_reference'] ?? '');
        $contribuicaoId = ContribuicaoPagamento::idDaReferencia($referencia);

        if ($contribuicaoId !== null) {
            $this->contribuicoes->aplicar($ordem, $ordemId, $contribuicaoId);

            return;
        }

        $pagamentoId = EventoPagamento::idDaReferencia($referencia);

        if ($pagamentoId === null) {
            return;
        }

        $confirmada = DB::transaction(function () use ($ordem, $ordemId, $pagamentoId): ?EventoInscricao {
            $pagamento = EventoPagamento::query()->lockForUpdate()->find($pagamentoId);

            if ($pagamento === null || ($pagamento->gateway_id !== null && $pagamento->gateway_id !== $ordemId)) {
                return null;
            }

            $status = (string) ($ordem['status'] ?? '');
            $detalhe = (string) ($ordem['status_detail'] ?? '');

            if ($status === 'processed' && $detalhe === 'accredited') {
                return $this->confirmar($pagamento, $ordem);
            }

            match (true) {
                $status === 'refunded' => $this->estornar($pagamento),
                $status === 'charged_back', $detalhe === 'partially_refunded' => $pagamento->update(['requer_revisao' => true]),
                in_array($status, ['canceled', 'failed'], true) => $this->encerrar($pagamento),
                default => null,
            };

            return null;
        });

        if ($confirmada?->email !== null) {
            Mail::to($confirmada->email)->queue(new InscricaoNoEvento($confirmada));
        }
    }

    /**
     * Fecha só a tentativa. A inscrição continua pendente para a pessoa pagar de
     * outro jeito; quem libera a vaga é `ibpaz:expirar-inscricoes`, no fim do prazo.
     */
    public function encerrar(EventoPagamento $pagamento): void
    {
        if ($pagamento->status->emAberto()) {
            $pagamento->update(['status' => StatusPagamento::Cancelado]);
        }
    }

    /**
     * @param  array<string, mixed>  $ordem
     */
    private function confirmar(EventoPagamento $pagamento, array $ordem): ?EventoInscricao
    {
        if (in_array($pagamento->status, [StatusPagamento::Pago, StatusPagamento::Estornado], true)) {
            return null;
        }

        $inscricao = $pagamento->inscricao;
        $valorPago = (float) ($ordem['total_paid_amount'] ?? 0);

        $podeConfirmar = $pagamento->status->emAberto()
            && $inscricao->status === StatusInscricao::Pendente
            && $valorPago + 0.001 >= (float) $pagamento->valor;

        // O dinheiro entrou, mas não há inscrição viva para ele (expirou ou foi
        // cancelada no mesmo instante) ou o valor não fecha. Confirmar sozinho
        // poderia estourar as vagas, e ignorar perderia o rastro do dinheiro.
        if (! $podeConfirmar) {
            $pagamento->update([
                'status' => StatusPagamento::Pago,
                'pago_em' => now(),
                'requer_revisao' => true,
            ]);

            Log::warning('Pagamento de evento precisa de revisão.', ['evento_pagamento_id' => $pagamento->id]);

            return null;
        }

        $pagamento->update(['status' => StatusPagamento::Pago, 'pago_em' => now()]);

        $inscricao->update([
            'status' => StatusInscricao::Confirmada,
            'valor_pago' => $pagamento->valor,
            'forma_pagamento' => $this->forma($ordem),
            'pagamento_expira_em' => null,
        ]);

        $this->financeiro->sincronizarInscricao($inscricao);

        return $inscricao;
    }

    /** Estorno feito direto no painel do Mercado Pago. O do IBPaz já chega `Estornado`. */
    private function estornar(EventoPagamento $pagamento): void
    {
        if ($pagamento->status !== StatusPagamento::Pago) {
            return;
        }

        $pagamento->update(['status' => StatusPagamento::Estornado]);
        $inscricao = $pagamento->inscricao;

        if ($inscricao->status === StatusInscricao::Cancelada) {
            return;
        }

        $this->financeiro->estornarInscricao($inscricao);
        $inscricao->update(['status' => StatusInscricao::Cancelada]);
    }

    /**
     * @param  array<string, mixed>  $ordem
     */
    private function forma(array $ordem): string
    {
        $metodo = data_get($ordem, 'transactions.payments.0.payment_method');
        $id = (string) data_get($metodo, 'id', '');

        return match (true) {
            $id === 'pix' => 'Pix',
            default => match ((string) data_get($metodo, 'type', '')) {
                'credit_card' => 'Cartão de crédito',
                'debit_card' => 'Cartão de débito',
                'ticket' => 'Boleto',
                'account_money' => 'Saldo Mercado Pago',
                default => 'Mercado Pago',
            },
        };
    }
}
