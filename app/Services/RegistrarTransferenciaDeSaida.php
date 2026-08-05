<?php

namespace App\Services;

use App\Enums\StatusMembro;
use App\Models\Membro;
use App\Models\TransferenciaSaida;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Transferência de saída: o membro deixa a IBPaz para outra igreja.
 *
 * Duas coisas acontecem juntas e não podem se separar — o registro da
 * transferência (que vira a carta em PDF) e a mudança de status do membro, com
 * a linha correspondente no histórico.
 */
class RegistrarTransferenciaDeSaida
{
    public function __construct(
        private readonly GerenciarStatusDoMembro $status,
    ) {}

    public function registrar(
        Membro $membro,
        string $igrejaDestino,
        ?string $cidade,
        ?string $estado,
        Carbon $data,
        ?string $observacoes = null,
        ?User $responsavel = null,
    ): TransferenciaSaida {
        return DB::transaction(function () use (
            $membro, $igrejaDestino, $cidade, $estado, $data, $observacoes, $responsavel
        ): TransferenciaSaida {
            $transferencia = TransferenciaSaida::create([
                'membro_id' => $membro->getKey(),
                'igreja_destino' => $igrejaDestino,
                'cidade_destino' => $cidade,
                'estado_destino' => $estado,
                'data' => $data,
                'observacoes' => $observacoes,
                'registrado_por' => $responsavel?->getKey(),
            ]);

            $destino = trim($igrejaDestino.' '.trim(($cidade ?? '').'/'.($estado ?? ''), '/'));

            $this->status->alterar(
                $membro,
                StatusMembro::Transferido,
                $data,
                "Transferido para {$destino}.",
                $responsavel,
            );

            return $transferencia;
        });
    }
}
