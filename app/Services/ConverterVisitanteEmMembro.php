<?php

namespace App\Services;

use App\Enums\SituacaoVisitante;
use App\Models\Membro;
use App\Models\Visitante;
use App\Support\VinculosDePessoa;
use Illuminate\Support\Facades\DB;

/**
 * Fecha a passagem de visitante para membro.
 *
 * A ficha nasce pelo caminho de sempre, no cadastro ou no batismo. Aqui so se liga o
 * visitante a ela e se repassa o que estava no nome dele, para a mesma pessoa nao ficar
 * em dois lugares. Quem chama ja esta numa transacao com a criacao do membro.
 */
class ConverterVisitanteEmMembro
{
    public function concluir(Visitante $visitante, Membro $membro): void
    {
        DB::transaction(function () use ($visitante, $membro): void {
            $visitante->update([
                'situacao' => SituacaoVisitante::Membro,
                'membro_id' => $membro->id,
            ]);

            VinculosDePessoa::repassar($visitante->id, $membro->id);
        });
    }
}
