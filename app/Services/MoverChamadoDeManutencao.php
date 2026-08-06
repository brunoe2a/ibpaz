<?php

namespace App\Services;

use App\Enums\StatusChamado;
use App\Models\ChamadoManutencao;
use App\Models\ChamadoMovimento;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Move um chamado de status, respeitando o fluxo e deixando linha do tempo.
 *
 * O fluxo (aberto → em andamento → concluído, cancelável enquanto aberto) vive
 * no enum `StatusChamado`; aqui só se aplica a decisão dele e se grava o
 * movimento na mesma transação — status novo sem registro de quem mudou é o que
 * transforma um histórico em adivinhação.
 */
class MoverChamadoDeManutencao
{
    public function mover(
        ChamadoManutencao $chamado,
        StatusChamado $destino,
        ?Carbon $dataConclusao = null,
        ?string $observacao = null,
        ?string $custo = null,
        ?User $responsavel = null,
    ): ChamadoMovimento {
        $atual = $chamado->status;

        if ($atual === $destino) {
            throw new RuntimeException('O chamado já está neste status.');
        }

        if (! $atual->permiteIrPara($destino)) {
            throw new RuntimeException(
                "Não é possível ir de \"{$atual->rotulo()}\" para \"{$destino->rotulo()}\"."
            );
        }

        return DB::transaction(function () use (
            $chamado, $atual, $destino, $dataConclusao, $observacao, $custo, $responsavel
        ): ChamadoMovimento {
            $chamado->status = $destino;

            if ($destino === StatusChamado::Concluido) {
                $chamado->data_conclusao = $dataConclusao;
                $chamado->observacoes_conclusao = $observacao;
            }

            // Reabrir limpa a conclusão: manter a data antiga faria o relatório
            // contar como concluído algo que voltou para a fila.
            if ($destino === StatusChamado::Aberto) {
                $chamado->data_conclusao = null;
                $chamado->observacoes_conclusao = null;
            }

            if ($custo !== null) {
                $chamado->custo = $custo;
            }

            $chamado->save();

            return ChamadoMovimento::create([
                'chamado_manutencao_id' => $chamado->getKey(),
                'status_anterior' => $atual,
                'status_novo' => $destino,
                'observacao' => $observacao,
                'registrado_por' => $responsavel?->getKey(),
            ]);
        });
    }

    /** Primeira linha da linha do tempo, criada junto com o chamado. */
    public function registrarAbertura(ChamadoManutencao $chamado, ?User $responsavel = null): ChamadoMovimento
    {
        return ChamadoMovimento::create([
            'chamado_manutencao_id' => $chamado->getKey(),
            'status_anterior' => null,
            'status_novo' => $chamado->status,
            'observacao' => 'Chamado aberto.',
            'registrado_por' => $responsavel?->getKey(),
        ]);
    }
}
