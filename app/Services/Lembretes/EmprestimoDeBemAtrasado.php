<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\Bem;
use App\Services\Patrimonio\CadastroDeBens;

class EmprestimoDeBemAtrasado implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'bem_emprestimo';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $hoje = now('America/Cuiaba')->toDateString();

        foreach (Bem::query()->where('status', 'emprestado')->whereDate('previsao_devolucao', '<', $hoje)->get() as $bem) {
            foreach (CadastroDeBens::equipe($bem->congregacao_id) as $usuario) {
                yield new Lembrete($bem, $usuario, 'Empréstimo atrasado', "{$bem->plaqueta} ({$bem->nome}) não voltou na data prevista.", route('patrimonio.show', $bem), (string) $bem->previsao_devolucao?->toDateString());
            }
        }
    }
}
