<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\Tarefa;

class TarefaVencendo implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'tarefa';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $data = now('America/Cuiaba')->addDays($antecedenciaEmDias)->toDateString();

        $tarefas = Tarefa::query()->abertas()->whereDate('prazo', $data)->whereNotNull('responsavel_id')->with('responsavel')->get();

        foreach ($tarefas as $tarefa) {
            if ($tarefa->responsavel !== null) {
                yield new Lembrete(
                    $tarefa,
                    $tarefa->responsavel,
                    'Tarefa perto do prazo',
                    // Pastoral nao leva titulo: o aviso pode sair por e-mail ou WhatsApp.
                    $tarefa->tipo === 'pastoral' ? 'Você tem uma tarefa pastoral perto do prazo.' : $tarefa->titulo,
                    route('tarefas.show', $tarefa),
                );
            }
        }
    }
}
