<?php

namespace App\Services\Patrimonio;

use App\Models\Bem;
use App\Models\Inventario;
use App\Models\InventarioItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventarioDeBens
{
    public function __construct(private readonly MovimentarBem $movimentos) {}

    /**
     * Fotografia dos bens na abertura. Bem criado depois fica de fora.
     *
     * @param  array{congregacao_id: int, nome: string}  $dados
     */
    public function abrir(array $dados, User $responsavel): Inventario
    {
        return DB::transaction(function () use ($dados, $responsavel): Inventario {
            $inventario = Inventario::create([...$dados, 'inicio' => now('America/Cuiaba')->toDateString(), 'responsavel_id' => $responsavel->id]);

            Bem::query()->emUso()->where('congregacao_id', $dados['congregacao_id'])->get(['id', 'setor_id'])
                ->each(fn (Bem $bem) => InventarioItem::create([
                    'inventario_id' => $inventario->id,
                    'bem_id' => $bem->id,
                    'setor_esperado_id' => $bem->setor_id,
                ]));

            return $inventario;
        });
    }

    /** Aceita o texto do QR ou a plaqueta digitada. Nunca muda o cadastro do bem. */
    public function conferir(Inventario $inventario, string $codigo, int $setorId, string $estado, User $usuario): InventarioItem
    {
        $this->aberto($inventario);

        if (preg_match('/[A-Z]{3}-\d{6}/', strtoupper($codigo), $achado) !== 1) {
            throw ValidationException::withMessages(['codigo' => 'Código não reconhecido.']);
        }

        $item = InventarioItem::query()
            ->where('inventario_id', $inventario->id)
            ->whereHas('bem', fn ($q) => $q->where('plaqueta', $achado[0]))
            ->first();

        if ($item === null) {
            throw ValidationException::withMessages(['codigo' => 'Este bem não faz parte do inventário.']);
        }

        $item->update([
            'situacao' => $item->setor_esperado_id === $setorId ? 'conferido' : 'outro_setor',
            'setor_encontrado_id' => $setorId,
            'estado' => $estado,
            'conferido_por' => $usuario->id,
            'conferido_em' => now(),
        ]);

        return $item;
    }

    /** O que ficou sem conferir vira `nao_encontrado`. Baixar continua decisao de alguem. */
    public function concluir(Inventario $inventario): void
    {
        $this->aberto($inventario);

        DB::transaction(function () use ($inventario): void {
            $inventario->itens()->where('situacao', 'pendente')->update(['situacao' => 'nao_encontrado']);
            $inventario->update(['status' => 'concluido', 'fim' => now('America/Cuiaba')->toDateString()]);
        });
    }

    /**
     * Acao em lote do relatorio de divergencias.
     *
     * @param  list<int>  $itens
     */
    public function corrigirSetores(Inventario $inventario, array $itens, User $usuario): int
    {
        if ($inventario->status !== 'concluido') {
            throw ValidationException::withMessages(['itens' => 'Conclua o inventário antes de atualizar os setores.']);
        }

        $divergentes = $inventario->itens()->whereIn('id', $itens)->where('situacao', 'outro_setor')->with('bem')->get();

        foreach ($divergentes as $item) {
            $bem = $item->bem;

            if ($bem !== null && $bem->status !== 'baixado' && $bem->setor_id !== $item->setor_encontrado_id) {
                $this->movimentos->transferir($bem, [
                    'congregacao_id' => $bem->congregacao_id,
                    'setor_id' => $item->setor_encontrado_id,
                    'observacao' => "Inventário {$inventario->nome}",
                ], $usuario);
            }
        }

        return $divergentes->count();
    }

    private function aberto(Inventario $inventario): void
    {
        if ($inventario->status !== 'aberto') {
            throw ValidationException::withMessages(['codigo' => 'Este inventário já foi concluído.']);
        }
    }
}
