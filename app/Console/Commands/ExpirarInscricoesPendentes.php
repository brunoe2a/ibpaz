<?php

namespace App\Console\Commands;

use App\Enums\StatusInscricao;
use App\Enums\StatusPagamento;
use App\Exceptions\FalhaNoGateway;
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
}
