<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Models\Evento;
use App\Models\User;

class EventoProximo implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'evento';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $data = now('America/Cuiaba')->addDays($antecedenciaEmDias)->toDateString();

        $eventos = Evento::query()
            ->whereDate('data_inicio', $data)
            ->where('status', '!=', StatusEvento::Cancelado)
            ->with(['inscricoes' => fn ($inscricoes) => $inscricoes
                ->where('status', StatusInscricao::Confirmada)
                ->with('membro:id,email')])
            ->get();

        foreach ($eventos as $evento) {
            foreach ($evento->inscricoes as $inscricao) {
                $conta = $inscricao->membro_id === null
                    ? null
                    : User::query()->where('membro_id', $inscricao->membro_id)->where('ativo', true)->first();
                $destino = $conta ?? $inscricao->email ?? $inscricao->membro?->email;

                if ($destino !== null) {
                    yield new Lembrete(
                        $inscricao,
                        $destino,
                        "Lembrete: {$evento->nome}",
                        "O evento começa em {$evento->data_inicio->format('d/m/Y')}".($evento->local ? ", em {$evento->local}." : '.'),
                    );
                }
            }
        }
    }
}
