<?php

namespace App\Console\Commands;

use App\Enums\StatusInscricao;
use App\Enums\StatusPagamento;
use App\Exceptions\FalhaNoGateway;
use App\Models\ContribuicaoPagamento;
use App\Models\EventoInscricao;
use App\Services\ConciliarOrdemDoMercadoPago;
use App\Services\MercadoPagoCliente;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Libera a vaga de quem não pagou no prazo.
 *
 * Consulta a ordem antes de cancelar: se o webhook se perdeu e o pagamento foi
 * feito, a inscrição é confirmada aqui em vez de ser derrubada.
 */
class ExpirarInscricoesPendentes extends Command
{
    protected $signature = 'ibpaz:expirar-inscricoes';

    protected $description = 'Cancela inscrições públicas com pagamento vencido e libera as vagas';

    public function handle(ConciliarOrdemDoMercadoPago $conciliar, MercadoPagoCliente $mercadoPago): int
    {
        $this->expirarContribuicoes($conciliar, $mercadoPago);

        $vencidas = EventoInscricao::query()
            ->where('status', StatusInscricao::Pendente->value)
            ->whereNotNull('pagamento_expira_em')
            ->where('pagamento_expira_em', '<', now())
            ->get();

        foreach ($vencidas as $inscricao) {
            $aberto = $inscricao->pagamentos()
                ->where('status', StatusPagamento::Aguardando->value)
                ->latest('id')
                ->first();

            try {
                if ($aberto?->gateway_id !== null) {
                    $conciliar->executar($aberto->gateway_id);

                    if ($aberto->fresh()?->status->emAberto() === true) {
                        $mercadoPago->cancelarOrdem($aberto->gateway_id);
                    }
                }
            } catch (FalhaNoGateway $erro) {
                // Fica para a próxima rodada: sem resposta do Mercado Pago, não
                // dá para saber se a pessoa pagou.
                report($erro);

                continue;
            }

            DB::transaction(function () use ($inscricao): void {
                $bloqueada = EventoInscricao::query()->lockForUpdate()->find($inscricao->id);

                if ($bloqueada?->status !== StatusInscricao::Pendente) {
                    return;
                }

                $bloqueada->pagamentos()
                    ->where('status', StatusPagamento::Aguardando->value)
                    ->get()
                    ->each->update(['status' => StatusPagamento::Cancelado]);

                $bloqueada->update(['status' => StatusInscricao::Cancelada, 'pagamento_expira_em' => null]);
            });
        }

        return self::SUCCESS;
    }

    /** Sem resposta do Mercado Pago, fica para a proxima rodada: a pessoa pode ter pago. */
    private function expirarContribuicoes(ConciliarOrdemDoMercadoPago $conciliar, MercadoPagoCliente $mercadoPago): void
    {
        $vencidos = ContribuicaoPagamento::query()
            ->where('status', ContribuicaoPagamento::AGUARDANDO)
            ->where('created_at', '<', now()->subHours(24))
            ->get();

        foreach ($vencidos as $pagamento) {
            try {
                if ($pagamento->gateway_id !== null) {
                    $conciliar->executar($pagamento->gateway_id);

                    if ($pagamento->fresh()?->status === ContribuicaoPagamento::AGUARDANDO) {
                        $mercadoPago->cancelarOrdem($pagamento->gateway_id);
                    }
                }
            } catch (FalhaNoGateway $erro) {
                report($erro);

                continue;
            }

            ContribuicaoPagamento::query()
                ->whereKey($pagamento->id)
                ->where('status', ContribuicaoPagamento::AGUARDANDO)
                ->update(['status' => ContribuicaoPagamento::CANCELADO]);
        }
    }
}
