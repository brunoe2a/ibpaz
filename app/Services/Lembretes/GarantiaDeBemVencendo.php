<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\Bem;
use App\Services\Patrimonio\CadastroDeBens;

class GarantiaDeBemVencendo implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'bem_garantia';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $alvo = now('America/Cuiaba')->addDays($antecedenciaEmDias)->toDateString();

        foreach (Bem::query()->emUso()->whereDate('garantia_ate', $alvo)->get() as $bem) {
            foreach (CadastroDeBens::equipe($bem->congregacao_id) as $usuario) {
                yield new Lembrete($bem, $usuario, 'Garantia vencendo', "A garantia de {$bem->plaqueta} ({$bem->nome}) vence em {$antecedenciaEmDias} dias.", route('patrimonio.show', $bem));
            }
        }
    }
}
