<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Enums\StatusEscala;
use App\Models\EscalaRefeicao;
use App\Models\User;

class EscalaDaCozinha implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'escala';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $data = now('America/Cuiaba')->addDays($antecedenciaEmDias)->toDateString();

        $escalas = EscalaRefeicao::query()
            ->whereDate('data', $data)
            ->where('status', '!=', StatusEscala::Cancelada)
            ->with('equipe:id,escala_refeicao_id,membro_id')
            ->get();

        foreach ($escalas as $escala) {
            $membros = $escala->equipe->pluck('membro_id')
                ->push($escala->membro_responsavel_id)
                ->filter()
                ->unique();

            $contas = User::query()->whereIn('membro_id', $membros)->where('ativo', true)->get();

            foreach ($contas as $conta) {
                yield new Lembrete(
                    $escala,
                    $conta,
                    'Você está na escala da cozinha',
                    "Escala de {$escala->data->format('d/m/Y')}, turno da {$escala->rotuloDoTurno()}.",
                    route('portal.index'),
                );
            }
        }
    }
}
