<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\ContaPagar;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ContaAPagarAtrasada implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'conta_atrasada';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $contas = ContaPagar::query()->emAberto()
            ->whereDate('vencimento', '<', now('America/Cuiaba')->toDateString())
            ->get();

        yield from self::avisos($contas, 'Conta a pagar atrasada');
    }

    /**
     * @param  Collection<int, ContaPagar>  $contas
     * @return iterable<Lembrete>
     */
    public static function avisos(Collection $contas, string $titulo): iterable
    {
        if ($contas->isEmpty()) {
            return;
        }

        $equipe = User::permission('financeiro.editar')->where('ativo', true)->get();

        foreach ($contas as $conta) {
            foreach ($equipe as $usuario) {
                if ($usuario->veTodasCongregacoes() || $usuario->congregacao_id === $conta->congregacao_id) {
                    yield new Lembrete(
                        $conta,
                        $usuario,
                        $titulo,
                        "{$conta->descricao}, vencimento em {$conta->vencimento->format('d/m/Y')}.",
                        route('financeiro.contas-pagar.index'),
                    );
                }
            }
        }
    }
}
