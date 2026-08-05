<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saída de um membro da IBPaz para outra igreja.
 *
 * A entrada por transferência não tem tabela própria — ela é a própria ficha de
 * membro com `forma_entrada = transferencia` e o bloco "Igreja anterior"
 * preenchido. A saída precisa de registro próprio porque gera uma **carta de
 * transferência** e é um evento datado, não um estado.
 *
 * @property int $id
 * @property int $membro_id
 * @property string $igreja_destino
 * @property string|null $cidade_destino
 * @property string|null $estado_destino
 * @property CarbonInterface $data
 * @property string|null $observacoes
 * @property int|null $registrado_por
 */
#[Fillable([
    'membro_id', 'igreja_destino', 'cidade_destino', 'estado_destino',
    'data', 'observacoes', 'registrado_por',
])]
class TransferenciaSaida extends Model
{
    protected $table = 'transferencias_saida';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /**
     * Só as saídas de membros que este usuário pode ver.
     *
     * Reaproveita `Membro::visiveisPara()` em vez de repetir a regra de
     * congregação aqui — a regra de visibilidade tem um dono só.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDeMembrosVisiveisPara(Builder $query, User $usuario): void
    {
        $query->whereIn(
            'membro_id',
            Membro::query()->visiveisPara($usuario)->select('id'),
        );
    }

    /** @return BelongsTo<User, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
