<?php

namespace App\Models;

use App\Enums\CategoriaMovimentoEvento;
use App\Enums\TipoMovimentoEvento;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Entrada ou saída no financeiro do evento.
 *
 * @property int $id
 * @property int $evento_id
 * @property TipoMovimentoEvento $tipo
 * @property CategoriaMovimentoEvento $categoria
 * @property string $descricao
 * @property string $valor
 * @property CarbonInterface $data
 * @property string|null $origem_type
 * @property int|null $origem_id
 * @property int|null $registrado_por
 */
#[Fillable([
    'evento_id', 'tipo', 'categoria', 'descricao', 'valor', 'data',
    'origem_type', 'origem_id', 'registrado_por',
])]
class EventoMovimento extends Model
{
    protected $table = 'evento_movimentos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimentoEvento::class,
            'categoria' => CategoriaMovimentoEvento::class,
            'data' => 'date',
            'valor' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /**
     * O que gerou este lançamento (inscrição, compra, item de cantina).
     *
     * É o que permite estornar sem caçar o movimento pelo texto da descrição.
     *
     * @return MorphTo<Model, $this>
     */
    public function origem(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
