<?php

namespace App\Services;

use App\Enums\SituacaoVisitante;
use App\Enums\StatusMembro;
use App\Models\Membro;
use App\Models\User;
use App\Models\Visitante;
use Illuminate\Database\Eloquent\Builder;

/**
 * Busca unica de quem pode ser registrado num modulo: membro ativo, visitante ou
 * congregado. Cada tipo so aparece para quem tem permissao de ver aquele tipo.
 */
class BuscaDePessoas
{
    private const LIMITE = 20;

    public function __construct(private readonly ArquivoDoSistema $arquivos) {}

    /** @return list<array{tipo: string, id: int, nome: string, foto_url: string|null, categoria: string}> */
    public function buscar(User $usuario, string $termo): array
    {
        $termo = trim($termo);

        if (mb_strlen($termo) < 2) {
            return [];
        }

        $padrao = '%'.addcslashes($termo, '\\%_').'%';
        $pessoas = [];

        if ($usuario->can('membros.visualizar')) {
            $membros = Membro::query()
                ->visiveisPara($usuario)
                ->where('status', StatusMembro::Ativo)
                ->where(fn (Builder $busca) => $busca->where('nome', 'like', $padrao)->orWhere('celular', 'like', $padrao))
                ->orderBy('nome')
                ->limit(self::LIMITE)
                ->get(['id', 'nome', 'foto']);

            foreach ($membros as $membro) {
                $pessoas[] = [
                    'tipo' => 'membro',
                    'id' => $membro->id,
                    'nome' => $membro->nome,
                    'foto_url' => $this->arquivos->url($membro->foto),
                    'categoria' => 'Membro',
                ];
            }
        }

        if ($usuario->can('visitantes.visualizar')) {
            $visitantes = Visitante::query()
                ->visiveisPara($usuario)
                ->whereNull('anonimizado_em')
                ->where('situacao', '!=', SituacaoVisitante::Membro)
                ->where(fn (Builder $busca) => $busca->where('nome', 'like', $padrao)->orWhere('celular', 'like', $padrao))
                ->orderBy('nome')
                ->limit(self::LIMITE)
                ->get(['id', 'nome', 'categoria']);

            foreach ($visitantes as $visitante) {
                $pessoas[] = [
                    'tipo' => 'visitante',
                    'id' => $visitante->id,
                    'nome' => $visitante->nome,
                    'foto_url' => null,
                    'categoria' => $visitante->categoria->rotulo(),
                ];
            }
        }

        return array_slice($pessoas, 0, self::LIMITE);
    }
}
