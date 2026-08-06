<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Produto vendido na cantina do evento.
 *
 * @property int $id
 * @property int $evento_id
 * @property string $produto
 * @property string $preco_venda
 * @property int $quantidade_vendida
 */
#[Fillable(['evento_id', 'produto', 'preco_venda', 'quantidade_vendida'])]
class EventoCantinaItem extends Model
{
    protected $table = 'evento_cantina_itens';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['preco_venda' => 'decimal:2', 'quantidade_vendida' => 'integer'];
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

    public function total(): float
    {
        return round((float) $this->preco_venda * $this->quantidade_vendida, 2);
    }
}
