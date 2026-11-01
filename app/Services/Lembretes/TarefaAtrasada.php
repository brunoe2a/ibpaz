<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\Tarefa;

/** Um aviso por dia, nos tres primeiros dias de atraso. */
class TarefaAtrasada implements FonteDeLembretes
{
    private const MAXIMO_DE_AVISOS = 3;

    public function tipo(): string
    {
        return 'tarefa_atrasada';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $hoje = now('America/Cuiaba')->startOfDay();

        $tarefas = Tarefa::query()
            ->abertas()
            ->whereNotNull('responsavel_id')
            ->whereDate('prazo', '<', $hoje->toDateString())
            ->whereDate('prazo', '>=', $hoje->copy()->subDays(self::MAXIMO_DE_AVISOS)->toDateString())
            ->with('responsavel')
            ->get();

        foreach ($tarefas as $tarefa) {
            if ($tarefa->responsavel !== null && $tarefa->prazo !== null) {
                yield new Lembrete(
                    $tarefa,
                    $tarefa->responsavel,
                    'Tarefa atrasada',
                    $tarefa->tipo === 'pastoral' ? 'Você tem uma tarefa pastoral atrasada.' : $tarefa->titulo,
                    route('tarefas.show', $tarefa),
                    $hoje->toDateString(),
                );
            }
        }
    }
}
