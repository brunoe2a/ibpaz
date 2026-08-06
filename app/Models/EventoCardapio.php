<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cardápio de uma refeição do evento.
 *
 * @property int $id
 * @property int $evento_id
 * @property CarbonInterface|null $data
 * @property string $refeicao
 * @property string|null $descricao
 */
#[Fillable(['evento_id', 'data', 'refeicao', 'descricao'])]
class EventoCardapio extends Model
{
    protected $table = 'evento_cardapios';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }
}
