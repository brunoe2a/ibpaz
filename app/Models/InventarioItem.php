<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $inventario_id
 * @property int $bem_id
 * @property int|null $setor_esperado_id
 * @property int|null $setor_encontrado_id
 * @property string $situacao
 * @property string|null $estado
 * @property int|null $conferido_por
 * @property CarbonInterface|null $conferido_em
 */
#[Fillable(['inventario_id', 'bem_id', 'setor_esperado_id', 'setor_encontrado_id', 'situacao', 'estado', 'conferido_por', 'conferido_em'])]
class InventarioItem extends Model
{
    public const SITUACOES = ['pendente' => 'Pendente', 'conferido' => 'Conferido', 'outro_setor' => 'Em outro setor', 'nao_encontrado' => 'Não encontrado'];

    protected $table = 'inventario_itens';

    protected $attributes = ['situacao' => 'pendente'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['conferido_em' => 'datetime'];
    }

    /** @return BelongsTo<Bem, $this> */
    public function bem(): BelongsTo
    {
        return $this->belongsTo(Bem::class)->withTrashed();
    }

    /** @return BelongsTo<Setor, $this> */
    public function setorEsperado(): BelongsTo
    {
        return $this->belongsTo(Setor::class, 'setor_esperado_id');
    }

    /** @return BelongsTo<Setor, $this> */
    public function setorEncontrado(): BelongsTo
    {
        return $this->belongsTo(Setor::class, 'setor_encontrado_id');
    }
}
