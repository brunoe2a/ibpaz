<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Services\Patrimonio\CadastroDeBens;

class TombamentoParado implements FonteDeLembretes
{
    private const DIAS = 7;

    public function tipo(): string
    {
        return 'bem_tombamento';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $limite = now('America/Cuiaba')->subDays(self::DIAS)->toDateString();

        $parados = app(CadastroDeBens::class)->semBem()->whereDate('data_pagamento', '<', $limite)->get();

        foreach ($parados as $lancamento) {
            foreach (CadastroDeBens::equipe($lancamento->congregacao_id) as $usuario) {
                yield new Lembrete($lancamento, $usuario, 'Compra aguardando tombamento', "{$lancamento->descricao} ainda não virou bem no patrimônio.", route('patrimonio.tombamento'));
            }
        }
    }
}
