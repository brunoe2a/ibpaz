<?php

namespace App\Services;

use App\Enums\StatusTarefa;
use App\Models\Tarefa;
use App\Models\TarefaSerie;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Status com linha do tempo e, em tarefa recorrente, a proxima da serie. */
class ConcluirTarefa
{
    public function mudarStatus(Tarefa $tarefa, StatusTarefa $novo, User $autor): void
    {
        if ($tarefa->status === $novo) {
            return;
        }

        DB::transaction(function () use ($tarefa, $novo, $autor): void {
            $anterior = $tarefa->status;

            $tarefa->update([
                'status' => $novo,
                'concluida_em' => $novo === StatusTarefa::Concluida ? now() : null,
            ]);

            $tarefa->movimentos()->create([
                'status_anterior' => $anterior->value,
                'status_novo' => $novo->value,
                'autor_id' => $autor->id,
            ]);

            if ($novo === StatusTarefa::Concluida) {
                $this->criarProxima($tarefa);
            }
        });
    }

    public function criarSerie(mixed $frequencia): ?int
    {
        return in_array($frequencia, ['semanal', 'mensal', 'anual'], true)
            ? TarefaSerie::create(['frequencia' => $frequencia])->id
            : null;
    }

    /** Reabrir e concluir de novo nao cria uma segunda proxima. */
    private function criarProxima(Tarefa $tarefa): void
    {
        $serie = $tarefa->serie_id === null ? null : TarefaSerie::query()->find($tarefa->serie_id);

        if ($serie === null || Tarefa::query()->where('serie_id', $serie->id)->abertas()->exists()) {
            return;
        }

        $base = $tarefa->prazo ?? now('America/Cuiaba');

        $proxima = Tarefa::create([
            ...$tarefa->only(['congregacao_id', 'titulo', 'descricao', 'tipo', 'prioridade', 'responsavel_id', 'departamento_id', 'criado_por', 'serie_id']),
            'status' => StatusTarefa::AFazer,
            'prazo' => match ($serie->frequencia) {
                'semanal' => $base->copy()->addWeek(),
                'anual' => $base->copy()->addYear(),
                default => $base->copy()->addMonthNoOverflow(),
            },
        ]);

        foreach ($tarefa->itens as $item) {
            $proxima->itens()->create($item->only(['descricao', 'ordem']));
        }
    }
}
