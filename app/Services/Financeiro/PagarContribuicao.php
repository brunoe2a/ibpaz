<?php

namespace App\Services\Financeiro;

use App\Exceptions\FalhaNoGateway;
use App\Exceptions\InscricaoRecusada;
use App\Models\ContribuicaoPagamento;
use App\Services\MercadoPagoCliente;
use Illuminate\Support\Facades\DB;

class PagarContribuicao
{
    /** Pix vale 24 horas: e o mesmo prazo de `ibpaz:expirar-inscricoes` para contribuicao. */
    private const HORAS_DO_PIX = 24;

    public function __construct(
        private readonly MercadoPagoCliente $mercadoPago,
        private readonly ConciliarContribuicao $conciliar,
    ) {}

    public function comPix(ContribuicaoPagamento $pagamento, string $cpf = ''): void
    {
        if ($pagamento->pix_copia_e_cola !== null) {
            return;
        }

        $this->reservar($pagamento);

        $ordem = $this->criarOrdem($pagamento, [
            'payment_method' => ['id' => 'pix', 'type' => 'bank_transfer'],
            'expiration_time' => 'PT'.self::HORAS_DO_PIX.'H',
        ], $this->emailDoPagador($pagamento), $cpf);

        $copiaECola = data_get($ordem, 'transactions.payments.0.payment_method.qr_code');
        $qr = data_get($ordem, 'transactions.payments.0.payment_method.qr_code_base64');

        if (! is_string($copiaECola) || ! is_string($qr)) {
            $this->conciliar->fechar($pagamento->refresh(), ContribuicaoPagamento::CANCELADO);

            throw new InscricaoRecusada('Não conseguimos gerar o Pix agora. Tente de novo em alguns minutos.');
        }

        $pagamento->update(['pix_copia_e_cola' => $copiaECola, 'pix_qr_base64' => $qr]);
    }

    /** @param array{token: string, payment_method_id: string, payment_type: string, email: string, documento: string} $cartao */
    public function comCartao(ContribuicaoPagamento $pagamento, array $cartao): void
    {
        $this->reservar($pagamento);

        $ordem = $this->criarOrdem($pagamento, [
            'payment_method' => [
                'id' => $cartao['payment_method_id'],
                'type' => $cartao['payment_type'],
                'token' => $cartao['token'],
                'installments' => 1,
            ],
        ], $cartao['email'], $cartao['documento']);

        if (($ordem['status'] ?? null) === 'failed' || isset($ordem['errors'])) {
            throw new InscricaoRecusada('O cartão foi recusado. Volte e tente de novo, ou contribua com Pix.');
        }
    }

    /** Cada pagamento cria uma ordem so. A trava segura o clique duplo. */
    private function reservar(ContribuicaoPagamento $pagamento): void
    {
        DB::transaction(function () use ($pagamento): void {
            $atual = ContribuicaoPagamento::query()->lockForUpdate()->whereKey($pagamento->id)->sole();

            if ($atual->status !== ContribuicaoPagamento::AGUARDANDO || $atual->ordem_criada_em !== null) {
                throw new InscricaoRecusada('Este pagamento já foi iniciado. Se precisar, comece de novo.');
            }

            $atual->update(['ordem_criada_em' => now()]);
        });
    }

    /**
     * @param  array<string, mixed>  $transacao
     * @return array<string, mixed>
     */
    private function criarOrdem(ContribuicaoPagamento $pagamento, array $transacao, string $email, string $cpf): array
    {
        try {
            $ordem = $this->mercadoPago->criarOrdem($pagamento, $transacao, (string) $pagamento->nome_informado, $email, $cpf);
        } catch (FalhaNoGateway $erro) {
            report($erro);
            $this->conciliar->fechar($pagamento->refresh(), ContribuicaoPagamento::CANCELADO);

            throw new InscricaoRecusada('Não conseguimos falar com o Mercado Pago agora. Tente de novo em alguns minutos.');
        }

        $ordemId = (string) ($ordem['id'] ?? '');

        if ($ordemId !== '') {
            $pagamento->update(['gateway_id' => $ordemId]);
            $this->conciliar->aplicar($ordem, $ordemId, $pagamento->id);
        }

        return $ordem;
    }

    /** O Mercado Pago exige um e-mail. Quem e anonimo fica com o da igreja. */
    private function emailDoPagador(ContribuicaoPagamento $pagamento): string
    {
        return $pagamento->email ?? (string) config('mail.from.address');
    }
}
