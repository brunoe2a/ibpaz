<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Item da lista de compras do evento.
 *
 * @property int $id
 * @property int $evento_id
 * @property string $item
 * @property string $quantidade
 * @property string|null $unidade
 * @property string|null $valor_previsto
 * @property string|null $valor_pago
 * @property bool $comprado
 * @property string|null $responsavel
 */
#[Fillable([
    'evento_id', 'item', 'quantidade', 'unidade',
    'valor_previsto', 'valor_pago', 'comprado', 'responsavel',
])]
class EventoCompra extends Model
{
    protected $table = 'evento_compras';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantidade' => 'decimal:2',
            'valor_previsto' => 'decimal:2',
            'valor_pago' => 'decimal:2',
            'comprado' => 'boolean',
        ];
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /** @return MorphMany<EventoMovimento, $this> */
    public function movimentos(): MorphMany
    {
        return $this->morphMany(EventoMovimento::class, 'origem');
    }

    /** Item comprado com valor pago é o que vira saída no financeiro. */
    public function geraSaida(): bool
    {
        return $this->comprado && $this->valor_pago !== null && (float) $this->valor_pago > 0;
    }
}
