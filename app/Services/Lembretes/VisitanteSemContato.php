<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\User;
use App\Models\Visitante;

/**
 * Avisa uma vez o responsavel pelo visitante ou, sem responsavel, quem edita visitantes
 * naquela congregacao. A antecedencia nao se aplica: o prazo e o da lista "Precisa de contato".
 */
class VisitanteSemContato implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'visitante';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $visitantes = Visitante::query()->precisandoDeContato()->with('responsavel')->get();

        foreach ($visitantes as $visitante) {
            $contas = $visitante->responsavel !== null
                ? collect([$visitante->responsavel])
                : User::permission('visitantes.editar')
                    ->where('ativo', true)
                    ->where(fn ($alcance) => $alcance
                        ->whereNull('congregacao_id')
                        ->orWhere('congregacao_id', $visitante->congregacao_id))
                    ->get();

            foreach ($contas as $conta) {
                yield new Lembrete(
                    $visitante,
                    $conta,
                    'Visitante aguardando contato',
                    "{$visitante->nome} está sem contato há mais de uma semana.",
                    route('visitantes.show', $visitante),
                );
            }
        }
    }
}
