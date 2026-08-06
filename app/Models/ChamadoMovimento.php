<?php

namespace App\Models;

use App\Enums\StatusChamado;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma linha da linha do tempo do chamado.
 *
 * @property int $id
 * @property int $chamado_manutencao_id
 * @property StatusChamado|null $status_anterior
 * @property StatusChamado $status_novo
 * @property string|null $observacao
 * @property int|null $registrado_por
 * @property CarbonInterface|null $created_at
 */
#[Fillable([
    'chamado_manutencao_id', 'status_anterior', 'status_novo',
    'observacao', 'registrado_por',
])]
class ChamadoMovimento extends Model
{
    protected $table = 'chamado_movimentos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_anterior' => StatusChamado::class,
            'status_novo' => StatusChamado::class,
        ];
    }

    /** @return BelongsTo<ChamadoManutencao, $this> */
    public function chamado(): BelongsTo
    {
        return $this->belongsTo(ChamadoManutencao::class, 'chamado_manutencao_id');
    }

    /** @return BelongsTo<User, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
