<?php

namespace App\Services;

use App\Enums\StatusMembro;
use App\Models\Membro;
use App\Models\MembroHistoricoStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Troca de status de um membro, sempre com rastro.
 *
 * Mudar `status` na unha nao conta a historia: quem transferiu, quando e por
 * que. Toda mudanca passa por aqui e deixa uma linha em
 * `membro_historico_status` — e as duas escritas vao juntas na transacao, para
 * nao existir status novo sem historico.
 */
class GerenciarStatusDoMembro
{
    public function alterar(
        Membro $membro,
        StatusMembro $novoStatus,
        Carbon $data,
        ?string $motivo = null,
        ?User $responsavel = null,
    ): MembroHistoricoStatus {
        return DB::transaction(function () use ($membro, $novoStatus, $data, $motivo, $responsavel): MembroHistoricoStatus {
            $anterior = $membro->status;

            $membro->status = $novoStatus;
            $membro->save();

            return MembroHistoricoStatus::create([
                'membro_id' => $membro->getKey(),
                'status_anterior' => $anterior,
                'status_novo' => $novoStatus,
                'data' => $data,
                'motivo' => $motivo,
                'registrado_por' => $responsavel?->getKey(),
            ]);
        });
    }

    /**
     * Registra o estado inicial de um membro recem-criado.
     *
     * Sem esta primeira linha, a linha do tempo do membro comecaria no meio —
     * a primeira mudanca apareceria sem um "de onde".
     */
    public function registrarEntrada(Membro $membro, ?User $responsavel = null): MembroHistoricoStatus
    {
        return MembroHistoricoStatus::create([
            'membro_id' => $membro->getKey(),
            'status_anterior' => null,
            'status_novo' => $membro->status,
            'data' => $membro->data_recebimento ?? $membro->created_at ?? now(),
            'motivo' => 'Entrada por '.$membro->forma_entrada->rotulo().'.',
            'registrado_por' => $responsavel?->getKey(),
        ]);
    }
}
