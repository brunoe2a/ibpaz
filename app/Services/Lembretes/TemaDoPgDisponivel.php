<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\PgLider;
use App\Models\PgTema;
use App\Models\User;

class TemaDoPgDisponivel implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'pg_tema';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $temas = PgTema::query()->where('created_at', '>=', now()->subDay())->get();

        if ($temas->isEmpty()) {
            return;
        }

        $lideres = PgLider::query()->whereNull('fim')->where('papel', 'lider')
            ->with('grupo:id,congregacao_id,status')
            ->get()
            ->filter(fn (PgLider $l): bool => $l->grupo !== null && $l->grupo->status !== 'encerrado');
        $contas = User::query()->whereIn('membro_id', $lideres->pluck('membro_id'))->where('ativo', true)->get()->keyBy('membro_id');

        foreach ($temas as $tema) {
            foreach ($lideres->where('grupo.congregacao_id', $tema->congregacao_id) as $lider) {
                $conta = $contas[$lider->membro_id] ?? null;

                if ($conta !== null) {
                    yield new Lembrete($tema, $conta, 'Tema novo do PG', $tema->titulo, route('portal.index'));
                }
            }
        }
    }
}
