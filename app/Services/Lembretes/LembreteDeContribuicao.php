<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\Membro;
use App\Models\User;

/** So para quem pediu, no portal. Sem cobranca e sem falar de valor. */
class LembreteDeContribuicao implements FonteDeLembretes
{
    private const DIA_DO_MES = 5;

    public function tipo(): string
    {
        return 'contribuicao_mensal';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $hoje = now('America/Cuiaba');

        if ((int) $hoje->format('j') !== self::DIA_DO_MES) {
            return;
        }

        $membros = Membro::query()->presentes()->where('lembrete_contribuicao', true)->get();
        $contas = User::query()->whereIn('membro_id', $membros->pluck('id'))->where('ativo', true)->get()->keyBy('membro_id');

        foreach ($membros as $membro) {
            $conta = $contas[$membro->id] ?? null;

            if ($conta !== null) {
                yield new Lembrete(
                    $membro,
                    $conta,
                    'Seu lembrete mensal',
                    'Este é o lembrete que você pediu no portal. Para desligar, é só abrir o portal.',
                    route('portal.index'),
                    $hoje->format('Y-m'),
                );
            }
        }
    }
}
