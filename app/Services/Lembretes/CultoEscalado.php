<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\Programacao;
use App\Models\ProgramacaoResponsavel;
use App\Models\User;

class CultoEscalado implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'culto';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $data = now('America/Cuiaba')->addDays($antecedenciaEmDias)->toDateString();

        $programacoes = Programacao::query()
            ->whereDate('data_inicio', $data)
            ->with('responsaveis')
            ->get();

        foreach ($programacoes as $programacao) {
            foreach ($programacao->responsaveis as $responsavel) {
                $conta = $responsavel->membro_id === null
                    ? null
                    : User::query()->where('membro_id', $responsavel->membro_id)->where('ativo', true)->first();

                if ($conta !== null) {
                    $funcao = ProgramacaoResponsavel::FUNCOES[$responsavel->funcao] ?? $responsavel->funcao;

                    yield new Lembrete(
                        $responsavel,
                        $conta,
                        "Você está escalado: {$programacao->titulo}",
                        "{$funcao}, em {$programacao->data_inicio->format('d/m/Y')}.",
                        route('portal.index'),
                    );
                }
            }
        }
    }
}
