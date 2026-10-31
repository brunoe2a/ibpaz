<?php

namespace App\Console\Commands;

use App\Enums\StatusInscricao;
use App\Exceptions\FalhaNoGateway;
use App\Models\EventoInscricao;
use App\Models\EventoPagamento;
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
            $pagamento = $inscricao->pagamentos()->latest('id')->first();

            if ($pagamento === null) {
                continue;
            }

            try {
                if ($pagamento->gateway_id !== null) {
                    $conciliar->executar($pagamento->gateway_id);

                    if ($pagamento->fresh()?->status->emAberto() === true) {
                        $mercadoPago->cancelarOrdem($pagamento->gateway_id);
                    }
                }
            } catch (FalhaNoGateway $erro) {
                // Fica para a próxima rodada: sem resposta do Mercado Pago, não
                // dá para saber se a pessoa pagou.
                report($erro);

                continue;
            }

            DB::transaction(function () use ($conciliar, $pagamento): void {
                $bloqueado = EventoPagamento::query()->lockForUpdate()->find($pagamento->id);

                if ($bloqueado instanceof EventoPagamento) {
                    $conciliar->encerrar($bloqueado);
                }
            });
        }

        return self::SUCCESS;
    }
}
