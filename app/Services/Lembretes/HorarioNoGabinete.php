<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\GabineteAgendamento;
use App\Models\User;

/** O texto nunca diz o motivo, em canal nenhum. */
class HorarioNoGabinete implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'gabinete';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $alvo = now('America/Cuiaba')->addDays($antecedenciaEmDias);

        $agendamentos = GabineteAgendamento::query()->where('status', 'confirmado')
            ->whereBetween('inicio_em', [$alvo->copy()->startOfDay()->utc(), $alvo->copy()->endOfDay()->utc()])
            ->with(['pastor', 'membro', 'visitante'])
            ->get();

        foreach ($agendamentos as $agendamento) {
            $hora = $agendamento->inicio_em->setTimezone('America/Cuiaba')->format('H\hi');
            $texto = "Você tem um horário no gabinete amanhã às {$hora}.";
            $titulo = 'Horário no gabinete';

            if ($agendamento->pastor !== null) {
                yield new Lembrete($agendamento, $agendamento->pastor, $titulo, $texto);
            }

            $conta = $agendamento->membro_id === null ? null : User::query()->where('membro_id', $agendamento->membro_id)->where('ativo', true)->first();
            $pessoa = $conta ?? $agendamento->pessoa()?->email;

            if (filled($pessoa)) {
                yield new Lembrete($agendamento, $pessoa, $titulo, $texto);
            }
        }
    }
}
