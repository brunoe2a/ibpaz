<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\ContaPagar;

class ContaAPagarVencendo implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'conta_vencendo';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $contas = ContaPagar::query()->emAberto()
            ->whereDate('vencimento', now('America/Cuiaba')->addDays($antecedenciaEmDias)->toDateString())
            ->get();

        yield from ContaAPagarAtrasada::avisos($contas, 'Conta a pagar vencendo');
    }
}
